<?php

declare(strict_types = 1);

namespace Civi\Herald\Channel;

use Civi\Herald\Vendor\Civico\Stdlib\Cast;

/**
 * Re-encrypts the stored channel secrets under the newest CRED key, for System.rotateKey.
 */
final class ChannelKeyRotation {

  private ChannelRegistry $registry;

  private \Civi\Core\SettingsBag $settings;

  public function __construct(?ChannelRegistry $registry = NULL, ?\Civi\Core\SettingsBag $settings = NULL) {
    $this->registry = $registry ?? ChannelRegistry::default();
    $this->settings = $settings ?? \Civi::settings();
  }

  /**
   * @return array{list<string>, list<string>} The channels changed, and those skipped for an unregistered type.
   */
  public function rekey(): array {
    $stored = $this->settings->get(ChannelStore::SETTING);
    $records = is_array($stored) ? $stored : [];
    $changed = [];
    $skipped = [];
    foreach ($records as $name => $record) {
      if (!is_array($record) || !is_array($record['config'] ?? NULL)) {
        continue;
      }
      $type = Cast::toString($record['type'] ?? '');
      if (!$this->registry->has($type)) {
        $skipped[] = (string) $name;
        continue;
      }
      $sealed = ChannelSecrets::rekeyed($this->registry->get($type)->getConfigSchema(), $record['config']);
      if ($sealed !== NULL) {
        $record['config'] = $sealed;
        $records[$name] = $record;
        $changed[] = (string) $name;
      }
    }
    if ($changed !== []) {
      $this->settings->set(ChannelStore::SETTING, $records);
    }
    return [$changed, $skipped];
  }

}
