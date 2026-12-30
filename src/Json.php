<?php

declare(strict_types=1);

namespace Trademinator\TelegramProtocol;

/** Strict JSON object codec. Payloads are strings and are never decoded here. */
final class Json
{
    public const DEFAULT_MAX_BYTES = 1048576;

    /** @return array<string, mixed> */
    public static function decode(
        #[\SensitiveParameter] string $json,
        int $maxBytes = self::DEFAULT_MAX_BYTES,
        ErrorCode $error = ErrorCode::InvalidEnvelope,
    ): array {
        self::size($json, $maxBytes);
        if (!json_validate($json, 32)) {
            throw new ProtocolException($error);
        }
        self::rejectDuplicateKeys($json, $error);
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
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            throw new ProtocolException(ErrorCode::InvalidEnvelope);
        }
        self::size($json, $maxBytes);
        return $json;
    }

    /** JSON syntax is already validated; this bounded scan only detects repeated object keys. */
    private static function rejectDuplicateKeys(#[\SensitiveParameter] string $json, ErrorCode $error): void
    {
        $stack = [];
        $containers = 0;
        $length = strlen($json);
        for ($offset = 0; $offset < $length; $offset++) {
            $char = $json[$offset];
            if ($char === '{' || $char === '[') {
                if (++$containers > 64) {
                    throw new ProtocolException($error);
                }
                $stack[] = [];
            } elseif ($char === '}' || $char === ']') {
                array_pop($stack);
            } elseif ($char === '"') {
                $start = $offset++;
                while ($offset < $length && $json[$offset] !== '"') {
                    if ($json[$offset] === '\\') {
                        $offset++;
                    }
                    $offset++;
                }
                $next = $offset + 1;
                $next += strspn($json, " \t\r\n", $next);
                if ($next < $length && $json[$next] === ':') {
                    $key = json_decode(substr($json, $start, $offset - $start + 1), true, 32, JSON_THROW_ON_ERROR);
                    $index = count($stack) - 1;
                    if (isset($stack[$index][$key]) || count($stack[$index]) >= 64) {
                        throw new ProtocolException($error);
                    }
                    $stack[$index][$key] = true;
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
