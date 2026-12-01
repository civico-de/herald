<?php

declare(strict_types = 1);

namespace Civi\Herald\Channel;

/**
 * Addresses a webhook must not reach: private, reserved, loopback, link-local
 * (cloud metadata) and anything that is no address at all.
 */
final class BlockedAddress {

  /**
   * IANA special-purpose ranges filter_var's private/reserved flags let through,
   * such as shared address space (100.64/10), multicast, NAT64 and 6to4.
   */
  private const RANGES = [
    '0.0.0.0/8',
    '100.64.0.0/10',
    '169.254.0.0/16',
    '192.0.0.0/24',
    '192.0.2.0/24',
    '198.18.0.0/15',
    '198.51.100.0/24',
    '203.0.113.0/24',
    '224.0.0.0/4',
    '240.0.0.0/4',
    '::/128',
    '::1/128',
    '64:ff9b::/96',
    '64:ff9b:1::/48',
    '100::/64',
    '2001::/23',
    '2001:db8::/32',
    '2002::/16',
    'fc00::/7',
    'fe80::/10',
    'fec0::/10',
    'ff00::/8',
  ];

  public static function is(string $ip): bool {
    if (filter_var($ip, FILTER_VALIDATE_IP) === FALSE) {
      return TRUE;
    }
    $packed = (string) inet_pton($ip);
    // An IPv4-mapped IPv6 address, in any notation, is checked as the IPv4
    // address it carries; PHP 8.2's filter_var passes the hex form.
    if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
      $packed = substr($packed, 12);
      $ip = (string) inet_ntop($packed);
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === FALSE) {
      return TRUE;
    }
    foreach (self::RANGES as $range) {
      [$network, $bits] = explode('/', $range);
      if (self::prefix($packed, (int) $bits) === self::prefix((string) inet_pton($network), (int) $bits)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * The first $bits of a packed address; IPv4 and IPv6 never compare equal.
   */
  private static function prefix(string $packed, int $bits): string {
    $whole = intdiv($bits, 8);
    $rest = $bits % 8;
    $partial = $rest === 0 ? '' : chr(ord($packed[$whole] ?? "\0") & ((0xFF << (8 - $rest)) & 0xFF));
    return strlen($packed) . ':' . substr($packed, 0, $whole) . $partial;
  }

}
