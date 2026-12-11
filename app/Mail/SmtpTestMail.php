<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SmtpTestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Prueba de correo de BarberPass');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Si lees esto, el correo de BarberPass está bien configurado.</p>');
    }
}
