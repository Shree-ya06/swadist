# Swadista: SMS & OTP Setup (MSG91)

The website works **without** any key (Demo mode: OTP is shown on screen and SMS are only saved in *Admin → SMS Log*).
To send **real SMS**, follow these steps once. It takes roughly 1–3 days because of India's DLT approval.

## Step 1: DLT registration (mandatory in India)
Every commercial SMS in India must be registered with TRAI's DLT system through a telecom operator (Jio, Airtel, Vi, BSNL).
1. Register your business/entity on an operator's DLT portal (fee and documents are set by the operator; check the current amount, as these change).
2. Register a **Header (Sender ID)** of 6 letters, e.g. `SWADST`.
3. Register the **7 content templates** below. The wording must match exactly. `{#var#}` is where the value changes.
4. Wait for approval (templates usually take about 24–48 hours).

## Step 2: MSG91 account
1. Sign up at msg91.com and complete KYC.
2. Copy your **Auth Key** (Dashboard → API / Authkey).
3. In MSG91 add your DLT details and **Sender ID**.
4. Create one **Flow** (SMS template) for each message below. Use variable names `var1`, `var2`, `var3` in the order shown, and map each Flow to its approved DLT template.
5. Copy each Flow's **Template ID**.

## Step 3: Paste into `config/sms.php`
Open `config/sms.php` and put each value **between the empty quotes at the end of its line** (do not add new lines):
```php
define('MSG91_AUTH_KEY', getenv('MSG91_AUTH_KEY') ?: 'PASTE-YOUR-AUTH-KEY-HERE');
define('SMS_TPL_OTP', getenv('MSG91_TPL_OTP') ?: 'PASTE-FLOW-ID-HERE');   // otp
define('SMS_TPL_BOOKING', getenv('MSG91_TPL_BOOKING') ?: 'PASTE-FLOW-ID-HERE');   // booking_received
define('SMS_TPL_PAYMENT', getenv('MSG91_TPL_PAYMENT') ?: 'PASTE-FLOW-ID-HERE');   // payment_received
define('SMS_TPL_DISPATCH', getenv('MSG91_TPL_DISPATCH') ?: 'PASTE-FLOW-ID-HERE');   // dispatched
define('SMS_TPL_REACHED', getenv('MSG91_TPL_REACHED') ?: 'PASTE-FLOW-ID-HERE');   // reached
define('SMS_TPL_REMINDER', getenv('MSG91_TPL_REMINDER') ?: 'PASTE-FLOW-ID-HERE');   // reminder
define('SMS_TPL_THANKS', getenv('MSG91_TPL_THANKS') ?: 'PASTE-FLOW-ID-HERE');   // completed
```
On a real server you can instead set environment variables (`MSG91_AUTH_KEY`, `MSG91_TPL_OTP`, …) so the key is never stored in your code.

Then open **Admin → SMS Log**. It should say *Live mode*. Use *Send a test SMS* to confirm.

## The 7 templates to register

| # | Used for | Message (register this exact text on DLT) | MSG91 variables |
|---|---|---|---|
| 1 | OTP code | Your Swadista OTP is {#var#}. It is valid for 10 minutes. Do not share this code with anyone. | var1 |
| 2 | Booking received | Hi {#var#}, your Swadista booking {#var#} for {#var#} is received. Please pay the advance to lock your date. | var1, var2, var3 |
| 3 | Payment received | Swadista: payment of Rs {#var#} received for booking {#var#}. Balance due: Rs {#var#}. Thank you! | var1, var2, var3 |
| 4 | Food dispatched | Swadista: your food for booking {#var#} has left our kitchen for your venue. ETA {#var#}. Track it live in your account. | var1, var2 |
| 5 | Crew reached venue | Swadista: our team has reached your venue for booking {#var#}. Wishing you a wonderful event! | var1 |
| 6 | Event reminder (day before) | Swadista reminder: your event {#var#} is tomorrow, {#var#}. Our crew will arrive on time. Call us for any change. | var1, var2 |
| 7 | Thank you + review | Thank you for choosing Swadista! Please rate your event {#var#} in your account. Your feedback matters. | var1 |

Template type for all seven: **Service/Transactional** (OTP one is *Service Implicit* where the operator allows).

## When each SMS is sent
- **OTP**: registration and *Login with OTP* (6 digits, valid 10 minutes, 5 tries, 30-second resend gap, max 5 per hour per number)
- **Booking received**: when a customer completes a booking
- **Payment received**: customer pays online, or admin records an advance/balance payment
- **Food dispatched / Crew reached venue / Thank you + review**: when admin moves the order to stage 5 / 6 / 9 (sent once per change)
- **Reminder**: day before the event, via the *Send tomorrow's reminders* button on the Dispatch Board, or automatically with `cron/send_reminders.php` (Windows Task Scheduler / cron, once a day).

## Troubleshooting
- *Template ID … is not set*: paste that Flow's ID in `config/sms.php`.
- *PHP curl extension is not enabled*: in XAMPP open `php.ini`, remove `;` before `extension=curl`, restart Apache.
- Failed rows in **SMS Log** show MSG91's exact error message.
- SMS never block a booking or login. If MSG91 is down the page still works and the failure is logged.
