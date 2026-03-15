<?php
// int\classes\otp.php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function sendMail(array $arr): bool {
  global $settings;

  $to      = $arr['mail']    ?? null;
  $subject = $arr['subject'] ?? '';
  $body    = $arr['body']    ?? '';

  if (!$to || !$subject || !$body) {
    error_log('sendMail(): missing to/subject/body');
    return false;
  }

  $recipients = is_array($to) ? $to : [$to];

  $mail = new PHPMailer(true);

  try {
    $mail->SMTPDebug  = 0;
    $mail->isSMTP();
    $mail->Host       = (string)($settings['smtp_server'] ?? '');
    $mail->SMTPAuth   = !empty($settings['smtp_user']);
    $mail->Username   = (string)($settings['smtp_user'] ?? '');
    $mail->Password   = (string)($settings['smtp_pass'] ?? '');

    $proto = strtolower((string)($settings['smtp_protocol'] ?? 'tls'));
    if (in_array($proto, ['ssl', 'smtps'], true)) {
      $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif (in_array($proto, ['tls', 'starttls', '1'], true)) {
      $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    }

    $mail->Port = (int)($settings['smtp_port'] ?? 587);

    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = 'base64';

    $fromEmail = $settings['smtp_from'] ?? $settings['smtp_user'] ?? 'no-reply@localhost';
    $fromName  = $settings['site_name'] ?? 'Website';
    $mail->setFrom($fromEmail, $fromName);

    if (!empty($settings['support_email'])) {
      $mail->addReplyTo($settings['support_email'], $fromName);
    }

    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $body;
    $mail->AltBody = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>(\r?\n)?/i', "\n", $body))));

    foreach ($recipients as $recipient) {
      if (!$recipient) {
        continue;
      }

      $mail->clearAddresses();
      $mail->addAddress($recipient);
      $mail->send();
    }

    return true;
  } catch (Exception $e) {
    error_log('PHPMailer error: ' . $e->getMessage() . ' | ' . $mail->ErrorInfo);
    return false;
  }
}