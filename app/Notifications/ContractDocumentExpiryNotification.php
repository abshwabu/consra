<?php

namespace App\Notifications;

use App\Models\ContractDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContractDocumentExpiryNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly ContractDocument $contractDocument,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $doc = $this->contractDocument;

        return (new MailMessage())
            ->subject("Document Expiry Alert: {$doc->title} ({$doc->reference_number})")
            ->line("The {$doc->doc_type} \"{$doc->title}\" ({$doc->reference_number}) expires on {$doc->expiry_date->toDateString()}.")
            ->line("Current status: {$doc->status}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'contract_document_expiry',
            'contract_document_id' => $this->contractDocument->id,
            'project_id' => $this->contractDocument->project_id,
            'doc_type' => $this->contractDocument->doc_type,
            'reference_number' => $this->contractDocument->reference_number,
            'title' => $this->contractDocument->title,
            'expiry_date' => $this->contractDocument->expiry_date->toDateString(),
            'status' => $this->contractDocument->status,
        ];
    }
}
