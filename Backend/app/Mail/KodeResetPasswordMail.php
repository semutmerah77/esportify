<?php

namespace App\Mail;

use App\Models\KodeResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Fase 3 PB-16 — Email kode OTP lupa password (SD Lupa Password: kirimKodeOTP(email, kodeOTP)).
 * Berisi kode 6 angka dan keterangan masa berlaku (MENIT_BERLAKU).
 */
class KodeResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $kodeOTP)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Kode Verifikasi Lupa Password ESPORTIFY');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.kode-reset-password',
            with: [
                'kodeOTP' => $this->kodeOTP,
                'menitBerlaku' => KodeResetPassword::MENIT_BERLAKU,
            ],
        );
    }
}