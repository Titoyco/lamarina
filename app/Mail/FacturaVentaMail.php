<?php

namespace App\Mail;

use App\Models\Venta;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FacturaVentaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Venta $venta,
        public ?string $pdfBinary = null
    ) {}

    public function envelope(): Envelope
    {
        $fantasia = $this->venta->sucursal?->nombre_fantasia ?: 'La Marina';
        return new Envelope(
            subject: "{$this->venta->tipo_comprobante_nombre} #{$this->venta->comprobante} — {$fantasia}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.factura-venta',
            with: [
                'venta'     => $this->venta,
                'adjuntoPdf'=> !empty($this->pdfBinary),
            ],
        );
    }

    public function attachments(): array
    {
        if (empty($this->pdfBinary)) {
            return [];
        }

        $safeNum = preg_replace('/[^A-Za-z0-9\-_]/', '_', (string) $this->venta->comprobante);
        return [
            Attachment::fromData(fn () => $this->pdfBinary, "Factura_{$safeNum}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
