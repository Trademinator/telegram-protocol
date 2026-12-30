<?php

declare(strict_types=1);

use Trademinator\TelegramProtocol\ControlMessage;
use Trademinator\TelegramProtocol\DeliveryMessage;
use Trademinator\TelegramProtocol\Envelope;
use Trademinator\TelegramProtocol\FileMessage;
use Trademinator\TelegramProtocol\HandshakeOffer;
use Trademinator\TelegramProtocol\Negotiator;
use Trademinator\TelegramProtocol\ProtocolVersion;
use Trademinator\TelegramProtocol\SessionMessage;

// Accept an isolated consumer autoloader; never fall back to this checkout's vendor.
require $argv[1];
$fixtures = $argv[2];
$classes = [
    'v1' => Envelope::class, 'control-v1' => ControlMessage::class, 'delivery-v1' => DeliveryMessage::class,
    'session-v1' => SessionMessage::class, 'file-v1' => FileMessage::class,
];
$count = 0;
foreach ($classes as $directory => $class) {
    $paths = glob($fixtures . '/' . $directory . '/*.json');
    if ($paths === false || $paths === []) {
        throw new RuntimeException('Missing compatibility fixtures');
    }
    foreach ($paths as $path) {
        $message = $class::fromJson(file_get_contents($path), negotiatedVersion: ProtocolVersion::V1);
        if ($message->toJson() !== $class::fromJson($message->toJson())->toJson()) {
            throw new RuntimeException('Consumer round trip failed');
        }
        $count++;
    }
}
$offer = HandshakeOffer::fromJson('{"protocol_versions":["2","1"]}');
$selected = Negotiator::acceptSelection(Negotiator::selectionJson(Negotiator::select($offer)), $offer);
if ($selected !== ProtocolVersion::V1) {
    throw new RuntimeException('Consumer negotiation failed');
}
if (
    class_exists(PHPUnit\Framework\TestCase::class)
    || class_exists(Trademinator\TelegramProtocol\Tests\Fixtures\AutoloadProbe::class)
) {
    throw new RuntimeException('Development autoload leaked into consumer');
}
printf("Runtime-only consumer passed: %d historical records and negotiation.\n", $count);
