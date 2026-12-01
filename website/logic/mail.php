<?php
// E-Mail-Versand der Verwaltung. Mit config.php 'mail' => ['host' => …] über SMTP (PHPMailer), sonst über PHP mail().
// Zum lokalen Testen: 'mail' => ['file' => true] schreibt jede Mail nach logic/data/mail.log, statt sie zu senden.
function send_mail(array $to, string $subject, string $body): bool {
    $to = array_values(array_filter($to));
    if (!$to) return false;
    $c = (is_file(__DIR__ . '/config.php') ? (require __DIR__ . '/config.php') : [])['mail'] ?? [];
    $from = $c['from'] ?? 'verwaltung@' . preg_replace(['~^www\.~', '~:\d+$~'], '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    try {
        if (!empty($c['file'])) {
            @mkdir(__DIR__ . '/data', 0770);
            return (bool) file_put_contents(__DIR__ . '/data/mail.log', date('c') . "\nAn: " . implode(', ', $to) . "\nBetreff: $subject\n\n$body\n\n", FILE_APPEND);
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
