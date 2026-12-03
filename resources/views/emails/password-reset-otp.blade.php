<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Your Password</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f5; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased;">

    <!-- Main Wrapper -->
    <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f4f4f5; padding: 40px 20px;">
        <tr>
            <td align="center">
                <!-- Email Container -->
                <table width="100%" max-width="600" cellpadding="0" cellspacing="0" border="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
                    
                    <!-- Header -->
                    <tr>
                        <td align="center" style="background-color: #6b21a8; background-image: linear-gradient(135deg, #4c1d95, #7e22ce); padding: 30px 20px;">
                            <!-- Logo Placeholder -->
                            <table cellpadding="0" cellspacing="0" border="0" style="margin-bottom: 20px;">
                                <tr>
                                    <td align="center" style="background-color: rgba(255,255,255,0.2); border-radius: 12px; width: 60px; height: 60px;">
                                        <span style="color: #ffffff; font-size: 28px; font-weight: bold; line-height: 60px;">T</span>
                                    </td>
                                </tr>
                            </table>
                            <!-- Badge -->
                            <div style="display: inline-block; background-color: rgba(255,255,255,0.15); border-radius: 20px; padding: 6px 16px; margin-bottom: 15px;">
                                <span style="color: #ffffff; font-size: 11px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px;">Password Reset Verification</span>
                            </div>
                            <h1 style="color: #ffffff; margin: 0; font-size: 24px; font-weight: bold;">TCC Clinic Verification Code</h1>
                            <p style="color: rgba(255,255,255,0.8); margin: 5px 0 0 0; font-size: 14px;">Tagoloan Community College · Clinic Portal</p>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding: 40px 30px;">
                            <p style="margin: 0 0 15px 0; font-size: 16px; color: #111827; font-weight: bold;">
                                Hello {{ $name }},
                            </p>
                            <p style="margin: 0 0 30px 0; font-size: 15px; color: #4b5563; line-height: 1.6;">
                                We received a request to reset the password for your <strong>TCC Clinic</strong> account. Enter the 6-digit verification code below on the recovery screen to verify your account and set your new password:
                            </p>

                            <!-- OTP Box -->
                            <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #faf5ff; border-radius: 12px; padding: 25px 20px; margin-bottom: 30px;">
                                <tr>
                                    <td align="center">
                                        <p style="margin: 0 0 15px 0; font-size: 12px; color: #9333ea; font-weight: bold; text-transform: uppercase; letter-spacing: 1px;">
                                            Step 2 · Enter this 6-digit code
                                        </p>
                                        
                                        <!-- The Numbers -->
                                        <table cellpadding="0" cellspacing="0" border="0" style="margin: 0 auto 15px auto;">
                                            <tr>
                                                @foreach(str_split($otp) as $digit)
                                                <td align="center" style="padding: 0 4px;">
                                                    <div style="width: 40px; height: 50px; line-height: 50px; background-color: #ffffff; border: 2px solid #c084fc; border-radius: 8px; color: #4c1d95; font-size: 24px; font-weight: bold; text-align: center;">
                                                        {{ $digit }}
                                                    </div>
                                                </td>
                                                @endforeach
                                            </tr>
                                        </table>

                                        <p style="margin: 0; font-size: 12px; color: #6b7280;">
                                            Expires in <strong>15 minutes</strong> · Generated {{ now()->format('h:i A') }} (PHT)
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0 0 20px 0; font-size: 14px; color: #6b7280; text-align: center;">
                                Or tap the button below to open your password reset screen directly:
                            </p>

                            <!-- Button -->
                            <table width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center">
                                        <a href="{{ rtrim((string) config('services.frontend.url', 'https://tcc-clinic.cloud'), '/') }}/login?email={{ urlencode($user->email ?? '') }}" style="display: inline-block; background-color: #6b21a8; color: #ffffff; text-decoration: none; font-size: 15px; font-weight: bold; padding: 14px 30px; border-radius: 8px; margin-bottom: 30px;">
                                            Verify & Set New Password →
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <!-- Security Tip -->
                            <table width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f3f4f6; border-radius: 8px; padding: 15px;">
                                <tr>
                                    <td style="font-size: 13px; color: #4b5563; line-height: 1.5;">
                                        <strong>Security Tip:</strong> TCC Clinic staff will never ask for your 6-digit verification code. If you did not request this reset, you can safely ignore this message.
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center" style="padding: 20px; background-color: #f9fafb; border-top: 1px solid #e5e7eb;">
                            <p style="margin: 0 0 5px 0; font-size: 13px; font-weight: bold; color: #6b21a8;">
                                TCC Clinic Management System
                            </p>
                            <p style="margin: 0; font-size: 12px; color: #9ca3af;">
                                Tagoloan Community College · Philippines<br>
                                &copy; {{ date('Y') }} TCC Clinic Official Security · Automated System Notification
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>