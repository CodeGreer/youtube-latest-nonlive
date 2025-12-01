<?php namespace YTLNL;

class Crypto {
  private static function key(): string {
    return hash('sha256', AUTH_KEY . SECURE_AUTH_KEY, true);
  }
  public static function encrypt(?string $plain): string {
    if (!$plain) return '';
    $iv = random_bytes(16);
    $ct = openssl_encrypt($plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv.$ct);
  }
  public static function decrypt(?string $blob): string {
    if (!$blob) return '';
    $bin = base64_decode($blob, true);
    if ($bin === false || strlen($bin) < 17) return '';
    $iv = substr($bin, 0, 16);
    $ct = substr($bin, 16);
    return openssl_decrypt($ct, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv) ?: '';
  }
}
