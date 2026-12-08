<?php
// E-Mail-Versand der Verwaltung. Mit MAIL_HOST in logic/.env über SMTP (PHPMailer), sonst über PHP mail().
// Zum lokalen Testen: MAIL_FILE=1 schreibt jede Mail nach logic/data/mail.log, statt sie zu senden. Gilt nur, wo logic/.env.local liegt
// (also nie auf dem Server: dort stünden Anmeldecodes und Passwort-Links im Klartext); die Datei wird nach 7 Tagen geleert.
function send_mail(array $to, string $subject, string $body): bool {
    // Gerätekonten (Migration 0018) haben nur eine Platzhalter-Adresse und bekommen keine Mail
    $to = array_values(array_filter($to, fn($a) => $a && !str_ends_with(mb_strtolower((string) $a), '@geraete.invalid')));
    if (!$to) return false;
    $c = (is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [])['mail'] ?? [];
    $from = $c['from'] ?? 'verwaltung@' . preg_replace(['~^www\.~', '~:\d+$~'], '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    try {
        if (!empty($c['file'])) {
            @mkdir(__DIR__ . '/data', 0770);
            $log = __DIR__ . '/data/mail.log';
            $first = is_file($log) ? strtotime(strtok((string) file_get_contents($log, false, null, 0, 40), "\n")) : false;
            if ($first && $first < time() - 7 * 86400) file_put_contents($log, '');
            return (bool) file_put_contents($log, date('c') . "\nAn: " . implode(', ', $to) . "\nBetreff: $subject\n\n$body\n\n", FILE_APPEND);
        }
        if (!empty($c['host'])) {
            require_once __DIR__ . '/vendor/phpmailer/Exception.php';
            require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
            require_once __DIR__ . '/vendor/phpmailer/SMTP.php';
            $m = new PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = $c['host']; $m->Port = $c['port'] ?? 465; $m->SMTPAuth = true;
            $m->Username = $c['user'] ?? ''; $m->Password = $c['pass'] ?? '';
            $m->SMTPSecure = $c['secure'] ?? 'ssl';
            $m->CharSet = 'UTF-8';
            $m->setFrom($from, 'Feuerwehr Mariakirchen');
            if (count($to) === 1) $m->addAddress($to[0]); else foreach ($to as $addr) $m->addBCC($addr);
            $m->Subject = $subject; $m->Body = $body;
            return $m->send();
        }
        $headers = "From: Feuerwehr Mariakirchen <$from>\r\nContent-Type: text/plain; charset=UTF-8"
            . (count($to) > 1 ? "\r\nBcc: " . implode(', ', $to) : '');
        return @mail(count($to) === 1 ? $to[0] : '', '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
    } catch (Throwable $e) {
        error_log('E-Mail nicht versandt: ' . $e->getMessage());
        return false;
    }
}
