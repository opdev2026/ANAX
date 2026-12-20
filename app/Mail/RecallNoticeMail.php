<?php

namespace App\Mail;

use App\Models\Customer;
use App\Models\Recall;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a customer that lots they bought are recalled. Sent once per customer by RecallService::notifyCustomers.
 */
class RecallNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $lotNumbers
     */
    public function __construct(
        public Recall $recall,
        public Customer $customer,
        public array $lotNumbers,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Product recall notice {$this->recall->number}");
    }

    public function content(): Content
    {
        return new Content(htmlString: view('emails.recall-notice', [
            'recall' => $this->recall,
            'customer' => $this->customer,
            'lotNumbers' => $this->lotNumbers,
        ])->render());
    }
}
