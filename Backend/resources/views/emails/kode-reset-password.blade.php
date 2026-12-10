<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kode Verifikasi Lupa Password ESPORTIFY</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:8px;">
        <tr>
            <td style="padding:32px;">
                <h1 style="margin:0 0 16px;font-size:20px;">Kode Verifikasi Lupa Password</h1>
                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
                    Gunakan kode berikut untuk membuat password baru akun ESPORTIFY kamu.
                </p>
                <p style="margin:0 0 16px;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;">
                    {{ $kodeOTP }}
                </p>
                <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
                    Kode ini berlaku selama {{ $menitBerlaku }} menit dan hanya dapat digunakan satu kali.
                </p>
                <p style="margin:0;font-size:12px;line-height:1.6;color:#71717a;">
                    Jika kamu tidak meminta kode ini, abaikan email ini. Password kamu tidak akan berubah.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>