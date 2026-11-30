<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f3dde3;font-family:Arial,sans-serif;color:#2b1118;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#fff;border:1px solid #ead1d8;border-radius:14px;overflow:hidden;">
            <tr><td style="padding:28px 24px;background:#800020;color:#fff;text-align:center;">
                <h1 style="margin:0;font-size:22px;">TCC Clinic</h1>
                <p style="margin:7px 0 0;font-size:13px;">Tagoloan Community College Health Services</p>
            </td></tr>
            <tr><td style="padding:28px 24px;text-align:center;">
                <h2 style="margin:0 0 14px;color:#590015;font-size:20px;">Reset your password</h2>
                <p style="margin:0 0 20px;line-height:1.55;">Hello {{ $name }}, use this verification code to reset your TCC Clinic password.</p>
                <div style="display:inline-block;padding:14px 22px;border:2px dashed #800020;border-radius:10px;color:#800020;font-size:32px;font-weight:bold;letter-spacing:8px;">{{ $otp }}</div>
                <p style="margin:22px 0 0;line-height:1.55;color:#5e424a;">This code expires in 15 minutes. Do not share it with anyone.</p>
                <p style="margin:16px 0 0;font-size:12px;line-height:1.5;color:#745862;">If you did not request a reset, you can safely ignore this message or contact the clinic administrator.</p>
            </td></tr>
            <tr><td style="padding:16px 24px;background:#f3dde3;text-align:center;color:#590015;font-size:12px;">&copy; {{ now()->year }} TCC Clinic</td></tr>
        </table>
    </td></tr></table>
</body>
</html>
