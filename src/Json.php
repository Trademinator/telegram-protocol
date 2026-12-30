<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Strict JSON object codec. Payloads are strings and are never decoded here. */
final class Json
{
    public const DEFAULT_MAX_BYTES = 1048576;

    private const MAX_CONTAINERS = 64;
    private const MAX_MEMBERS = 64;

    /** @return array<string, mixed> */
    public static function decode(
        #[\SensitiveParameter] string $json,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        ErrorCode $error = ErrorCode::InvalidEnvelope,
    ): array {
        self::size($json, $maxBytes);
        // Validate syntax without materializing the tree so the structural scan can trust delimiters.
        if (!json_validate($json, 32)) {
            throw new ProtocolException($error);
        }
        self::checkStructure($json, $error);
        try {
            $object = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ProtocolException($error);
        }
        if (!$object instanceof \stdClass) {
            throw new ProtocolException($error);
        }
        // Keep nested objects distinct from arrays; each DTO checks its own shape.
        return get_object_vars($object);
    }

    /** @param array<string, mixed> $data */
    public static function encode(
        #[\SensitiveParameter] array $data,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
    ): string {
        try {
            $json = json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS,
            );
        } catch (\JsonException) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        self::size($json, $maxBytes);
        return $json;
    }

    /** Bound each key table and array before decoding. Ignore delimiters inside opaque strings. */
    private static function checkStructure(#[\SensitiveParameter] string $json, ErrorCode $error): void
    {
        $stack = [];
        $containers = 0;
        $length = strlen($json);
        for ($offset = 0; $offset < $length; $offset++) {
            $char = $json[$offset];
            if ($char === '{' || $char === '[') {
                if (++$containers > self::MAX_CONTAINERS) {
                    throw new ProtocolException($error);
                }
                $stack[] = ['commas' => 0, 'keys' => []];
            } elseif ($char === ',') {
                // In valid JSON each comma separates two members of the current object or array.
                if (++$stack[array_key_last($stack)]['commas'] >= self::MAX_MEMBERS) {
                    throw new ProtocolException($error);
                }
            } elseif ($char === '}' || $char === ']') {
                array_pop($stack);
            } elseif ($char === '"') {
                $start = $offset++;
                $offset += strcspn($json, '"\\', $offset);
                while ($json[$offset] === '\\') {
                    $offset += 2;
                    $offset += strcspn($json, '"\\', $offset);
                }
                $next = $offset + 1;
                $next += strspn($json, " \t\r\n", $next);
                if ($next < $length && $json[$next] === ':') {
                    $key = json_decode(substr($json, $start, $offset - $start + 1), true, 32, JSON_THROW_ON_ERROR);
                    $index = array_key_last($stack);
                    if (isset($stack[$index]['keys'][$key])) {
                        throw new ProtocolException($error);
                    }
                    $stack[$index]['keys'][$key] = true;
                }
            }
        }
    }

    private static function size(#[\SensitiveParameter] string $json, int $maxBytes): void
    {
        if ($maxBytes < 1) {
            throw new \InvalidArgumentException('maxBytes must be positive');
        }
        if (strlen($json) > $maxBytes) {
            throw new ProtocolException(ErrorCode::PayloadTooLarge);
        }
    }
}
