<?php

namespace App\Services\Ticket;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR Code du jeton. Correction d'erreur M (15 %) : lisible sur un écran rayé ou un papier froissé.
 */
class QrRenderer
{
    public function svg(string $token, int $size = 320): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd);

        return (new Writer($renderer))->writeString($token, 'UTF-8', ErrorCorrectionLevel::M());
    }

    /** PNG en data URI, pour le PDF. */
    public function pngDataUri(string $token, int $size = 600): string
    {
        $renderer = new GDLibRenderer($size, 2);

        return 'data:image/png;base64,'.base64_encode(
            (new Writer($renderer))->writeString($token, 'UTF-8', ErrorCorrectionLevel::M())
        );
    }
}
