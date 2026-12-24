# SPPOS Email Provider Setup Guide

## Supported Providers

Resend, Brevo, Mailgun, SendGrid, SMTP.

## Platform Admin

1. Open Platform settings (`/admin/settings`).
2. Set mail provider.
3. Enter API key (stored encrypted). Leave blank to keep the current key.
4. Set sender email/name, region, domain as needed.
5. Test connection with the Test email button.

## Sender email

- Verification links, admin sign-in codes and password reset links use the admin mail settings.
- Sender email: `mail_sender_email`; if empty, `support_email`.
- Sender name: `mail_sender_name`; if empty, `platform_name`.

## Provider notes

- Resend: sender domain must be verified at https://resend.com/domains. `onboarding@resend.dev` works only to the Resend account owner email.
- SMTP: enter the mail API key as `host:port:username:password`.
  Example Gmail: `smtp.gmail.com:587:you@gmail.com:app-password` (password is a Google app password).
  Any other value falls back to the smtp mailer in `.env`.

## Notes

- Email sending is synchronous; move to queues for scale.
- Failed sends are logged; no retry yet (planned).
