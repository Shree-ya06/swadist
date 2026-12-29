<?php
/**
 * Run once a day (e.g. 9 AM) to SMS customers whose event is tomorrow.
 *   Windows Task Scheduler:  C:\xampp\php\php.exe C:\xampp\htdocs\caterflow\cron\send_reminders.php
 *   Linux cron:              0 9 * * * php /path/to/caterflow/cron/send_reminders.php
 * (The admin Dispatch Board also has a manual "Send tomorrow's reminders" button.)
 */
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
[$sent, $failed] = send_event_reminders($conn);
echo date('Y-m-d H:i:s') . " reminders sent: $sent, failed: $failed\n";
