<?php

namespace App\Services;

use App\Models\Event;
use App\Models\QrCode;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Generates event QR tokens, SVG QR codes, and tracks scan counts.
 */
class QrCodeService
{
    public function createForEvent(Event $event, string $label = 'Primary Event QR'): QrCode
    {
        do {
            $code = bin2hex(random_bytes(5));
        } while (QrCode::query()->where('code', $code)->exists());

        return QrCode::query()->create([
            'event_id' => $event->getKey(),
            'code' => $code,
            'label' => $label,
            'is_active' => true,
            'scan_count' => 0,
        ]);
    }

    public function renderSvg(string $url, int $size = 320): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 2),
            new SvgImageBackEnd,
        );

        return (new Writer($renderer))->writeString($url);
    }

    public function recordScan(QrCode $qrCode): void
    {
        $qrCode->increment('scan_count');
        $qrCode->forceFill(['last_scanned_at' => now()])->save();
    }
}
