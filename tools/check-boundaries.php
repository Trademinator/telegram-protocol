<?php

declare(strict_types=1);

use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\ErrorCode;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Json;
use Trademinator\TelegramProtocol\ProtocolException;
use Trademinator\TelegramProtocol\SessionMessage;

require $argv[1] ?? dirname(__DIR__) . '/vendor/autoload.php';
$fixtures = $argv[2] ?? dirname(__DIR__) . '/tests/Fixtures';
$fail = static function (callable $call, ErrorCode $expected): void {
    try {
        $call();
    } catch (ProtocolException $exception) {
        if ($exception->errorCode === $expected) {
            return;
        }
        throw new RuntimeException('Unexpected boundary error');
    }
    throw new RuntimeException('Boundary was not enforced');
};
$cases = [
    [Envelope::class, 'v1/request.json', Json::DEFAULT_MAX_BYTES, 'payload'],
    [DeliveryMessage::class, 'delivery-v1/request.json', Json::DEFAULT_MAX_BYTES, 'payload'],
    [SessionMessage::class, 'session-v1/context_replace.json', Json::DEFAULT_MAX_BYTES, 'context'],
    [ControlMessage::class, 'control-v1/register-request.json', ControlMessage::DEFAULT_MAX_BYTES, null],
    [FileMessage::class, 'file-v1/file_offer.json', FileMessage::DEFAULT_MAX_BYTES, null],
];
foreach ($cases as [$class, $fixture, $limit, $field]) {
    $data = json_decode(file_get_contents($fixtures . '/' . $fixture), true, 32, JSON_THROW_ON_ERROR);
    $json = $class::fromArray($data)->toJson();
    $padded = $json . str_repeat(' ', $limit - strlen($json));
    if ($class::fromJson($padded)->toJson() !== $json) {
        throw new RuntimeException('Exact input limit failed');
    }
    $fail(fn () => $class::fromJson($padded . ' '), ErrorCode::PayloadTooLarge);
    $fail(fn () => $class::fromJson(str_repeat('x', $limit + 1)), ErrorCode::PayloadTooLarge);
    if ($field !== null) {
        $data[$field] = '';
        $overhead = strlen($class::fromArray($data)->toJson());
        // NUL expands to six wire bytes; Unicode and escaping are counted in bytes, not characters.
        $capacity = $limit - $overhead;
        $data[$field] = str_repeat("\0", intdiv($capacity, 6)) . str_repeat('x', $capacity % 6);
        $record = $class::fromArray($data);
        if (strlen($record->toJson()) !== $limit) {
            throw new RuntimeException('Exact encoded limit failed');
        }
        $baseline = memory_get_usage(true);
        for ($i = 0; $i < 8; $i++) {
            $wire = $record->toJson();
            $decoded = $class::fromJson($wire);
            if ($decoded->jsonSerialize()[$field] !== $data[$field]) {
                throw new RuntimeException('Opaque payload changed');
            }
            unset($wire, $decoded);
        }
        if (memory_get_usage(true) - $baseline > 8 * 1024 * 1024) {
            throw new RuntimeException('Repeated parsing retained excessive memory');
        }
        $data[$field] .= 'x';
        $fail(fn () => $class::fromArray($data)->toJson(), ErrorCode::PayloadTooLarge);
        unset($record);
    }
    unset($data, $padded, $json);
}
$handshake = '{"protocol_versions":["1"]}';
HandshakeOffer::fromJson($handshake . str_repeat(' ', 4096 - strlen($handshake)));
$fail(
    fn () => HandshakeOffer::fromJson($handshake . str_repeat(' ', 4097 - strlen($handshake))),
    ErrorCode::PayloadTooLarge,
);
// A broad object near the frame bound exercises duplicate-key tracking and allocation.
$members = [];
for ($i = 0; $i < 40000; $i++) {
    $members[] = '"k' . $i . '":0';
}
$wide = '{' . implode(',', $members) . '}';
unset($members);
$fail(fn () => Envelope::fromJson($wide), ErrorCode::InvalidEnvelope);
$fail(fn () => Envelope::fromJson(substr($wide, 0, -1) . ',"k0":1}'), ErrorCode::InvalidEnvelope);
unset($wide);
// Bound many small sibling values before PHP allocates the decoded object tree.
foreach (['{"v":0}', '0'] as $item) {
    $count = intdiv(Json::DEFAULT_MAX_BYTES - 12, strlen($item) + 1);
    $json = '{"items":[' . str_repeat($item . ',', $count - 1) . $item . ']}';
    $fail(fn () => Json::decode($json), ErrorCode::InvalidEnvelope);
    unset($json);
}
// Raw Unicode line separators in an opaque body must round-trip within the same byte budget.
$input = json_decode(file_get_contents($fixtures . '/delivery-v1/request.json'), true, 32, JSON_THROW_ON_ERROR);
$input['payload'] = str_repeat("\u{2028}\u{2029}", 150000);
$wire = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
if (DeliveryMessage::fromJson($wire)->toJson(strlen($wire)) !== $wire) {
    throw new RuntimeException('Unicode separator expansion');
}
printf(
    "Payload/memory boundaries passed on PHP %s; peak %.1f MiB.\n",
    PHP_VERSION,
    memory_get_peak_usage(true) / 1048576,
);
