<?php

declare(strict_types=1);

namespace App\Services;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use InvalidArgumentException;

final class VietQr
{
    private const MB_BIN = '970422';
    private const NAPAS_AID = 'A000000727';

    public static function validAccount(mixed $account): bool
    {
        return is_string($account) && preg_match('/^[0-9]{1,19}$/D', $account) === 1;
    }

    public static function pngDataUri(string $account, int $amountVnd, string $reference): string
    {
        $payload = self::payload($account, $amountVnd, $reference);
        $writer = new Writer(new GDLibRenderer(480, 4));
        $png = $writer->writeString($payload, 'ISO-8859-1', ErrorCorrectionLevel::M());

        return 'data:image/png;base64,'.base64_encode($png);
    }

    public static function payload(string $account, int $amountVnd, string $reference): string
    {
        if (!self::validAccount($account) || $amountVnd < 1 || strlen((string) $amountVnd) > 13
            || !preg_match('/^TB[0-9]{8}[A-Z0-9]{4}$/D', $reference)) {
            throw new InvalidArgumentException('Invalid VietQR transfer details.');
        }

        // NAPAS 247 account transfer. Account numbers are strings, including leading zeros.
        $recipient = self::field('00', self::MB_BIN).self::field('01', $account);
        $merchant = self::field('00', self::NAPAS_AID)
            .self::field('01', $recipient)
            .self::field('02', 'QRIBFTTA');

        $data = self::field('00', '01')
            .self::field('01', '12') // dynamic
            .self::field('38', $merchant)
            .self::field('53', '704') // VND, whole dong
            .self::field('54', (string) $amountVnd)
            .self::field('58', 'VN')
            .self::field('62', self::field('08', $reference))
            .'6304';

        return $data.self::crc16($data);
    }

    private static function field(string $tag, string $value): string
    {
        return $tag.sprintf('%02d', strlen($value)).$value;
    }

    // EMV CRC-16/CCITT-FALSE covers the payload through the CRC field header.
    private static function crc16(string $data): string
    {
        $crc = 0xFFFF;
        foreach (str_split($data) as $byte) {
            $crc ^= ord($byte) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
