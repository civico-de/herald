<?php

declare(strict_types = 1);

namespace Civi\Herald\Admin;

use Civi\Herald\Channel\ChannelKeyRotation;
use Civi\Herald\Channel\ChannelStore;

/**
 * System.rotateKey re-encrypts the channels' secrets under the newest CRED key.
 *
 * @group headless
 */
class RotateKeyTest extends AdminTestCase {

  private static function addKey(int $weight): string {
    return \Civi::service('crypto.registry')->addSymmetricKey([
      'key' => random_bytes(32),
      'suite' => 'aes-cbc',
      'tags' => ['CRED'],
      'weight' => $weight,
    ])['id'];
  }

  private static function keyOf(#[\SensitiveParameter] string $token): string {
    return \Civi::service('crypto.token')->parse($token)['k'];
  }

  /**
   * @return array<string, mixed>
   */
  private static function stored(string $name): array {
    return \Civi::settings()->get(ChannelStore::SETTING)[$name]['config'];
  }

  public function testRotateKeyMovesChannelSecretsToTheNewestKey(): void {
    $old = self::addKey(-1);
    $secret = bin2hex(random_bytes(8));
    self::call('saveChannel', [
      'name' => 'ops_bot',
      'isNew' => TRUE,
      'channel' => [
        'type' => 'telegram',
        'label' => 'Ops bot',
        'config' => ['bot_token' => $secret, 'chat_id' => '-100'],
      ],
    ]);
    $this->assertSame($old, self::keyOf(self::stored('ops_bot')['bot_token']));

    $new = self::addKey(-2);
    \Civi\Api4\System::rotateKey(FALSE)->setTag('CRED')->execute();

    $stored = self::stored('ops_bot');
    $this->assertSame($new, self::keyOf($stored['bot_token']));
    $this->assertSame('-100', $stored['chat_id']);
    $this->assertSame($secret, (new ChannelStore())->get('ops_bot')['config']['bot_token']);
  }

  public function testASecretAlreadyUnderTheNewestKeyIsLeftAlone(): void {
    self::addKey(-1);
    self::call('saveChannel', [
      'name' => 'ops_bot',
      'isNew' => TRUE,
      'channel' => [
        'type' => 'telegram',
        'label' => 'Ops bot',
        'config' => ['bot_token' => bin2hex(random_bytes(8)), 'chat_id' => '-100'],
      ],
    ]);
    $before = self::stored('ops_bot')['bot_token'];

    $this->assertSame([[], []], (new ChannelKeyRotation())->rekey());
    $this->assertSame($before, self::stored('ops_bot')['bot_token']);
  }

}
