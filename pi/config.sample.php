<?php
/* Secrets for the shared LLCT API — copy to /etc/llct/config.php on the Pi (NOT into the repo).
   sudo install -m 640 -o root -g www-data pi/config.sample.php /etc/llct/config.php && sudo nano /etc/llct/config.php
   Use SINGLE quotes around values (a $ inside double quotes breaks the password hash). */
return [
    // Outgoing e-mail for contact forms (any SMTP account: Microsoft 365, Google Workspace, Zoho, your host's mail …)
    'smtp_host'      => 'smtp.office365.com',
    'smtp_port'      => 587,
    'smtp_secure'    => 'tls',               // 'tls' for 587, 'ssl' for 465
    'smtp_user'      => 'website@llct.net',
    'smtp_pass'      => 'CHANGE-ME',
    'mail_from'      => 'website@llct.net',  // usually must be the same as smtp_user
    'mail_from_name' => 'LLCT Websites',

    // Password for the enquiries inbox at https://<any site>/api/admin/
    // Create the hash on the Pi:  php -r 'echo password_hash("your-password", PASSWORD_DEFAULT), "\n";'
    'admin_password_hash' => '',

    // Dev console — http://192.168.10.250/dev (health + deploy). Only the office network can open it.
    // Optional extra password (recommended if guests use the office Wi-Fi); leave '' for no password.
    'dev_password_hash' => '',
    'dev_allow_ips'     => ['192.168.10.0/24'],
    // 'deploy_keep_backups' => 10,

    // 'db' => '/var/lib/llct/llct.db',
    // 'rate_per_hour' => 5,
];
