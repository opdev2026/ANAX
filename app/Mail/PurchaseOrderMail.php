<?php

namespace App\Mail;

use App\Models\PurchaseOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sends a purchase order to the vendor. The rendered document is the message body and is attached as an HTML file.
 */
class PurchaseOrderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PurchaseOrder $purchaseOrder,
        public string $documentHtml,
        public ?string $message = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Purchase order {$this->purchaseOrder->number}");
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->documentHtml);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $html = $this->documentHtml;

        return [
            Attachment::fromData(fn (): string => $html, "{$this->purchaseOrder->number}.html")
                ->withMime('text/html'),
        ];
    }
}
