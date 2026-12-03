<?php

declare(strict_types = 1);

namespace Civi\Herald\Buffer;

use Civi\Core\HookInterface;
use Civi\Core\Service\AutoService;
use Civi\Herald\Vendor\Civico\Stdlib\Cast;
use CRM_Herald_ExtensionUtil as E;

/**
 * System checks on herald's own delivery pipeline. Parked rows stay in the
 * table by design, so they get their own check instead of counting as backlog.
 *
 * @service herald.buffer_checks
 */
final class BufferChecks extends AutoService implements HookInterface {

  public const BACKLOG = 'herald_buffer_backlog';

  public const DEAD_LETTER = 'herald_buffer_dead_letter';

  /**
   * @param array<int, \CRM_Utils_Check_Message> $messages
   */
  public function hook_civicrm_check(array &$messages): void {
    foreach ([self::BACKLOG => self::backlog(...), self::DEAD_LETTER => self::deadLetter(...)] as $name => $check) {
      $message = self::guarded($name, $check);
      if ($message !== NULL) {
        $messages[] = $message;
      }
    }
  }

  /**
   * A check that throws is reported as an error instead of breaking the status page.
   *
   * @param \Closure(): ?\CRM_Utils_Check_Message $check
   */
  public static function guarded(string $name, \Closure $check): ?\CRM_Utils_Check_Message {
    try {
      return $check();
    }
    catch (\Throwable $e) {
      return new \CRM_Utils_Check_Message(
        $name,
        E::ts('Could not check: %1', [1 => htmlspecialchars($e->getMessage())]),
        E::ts('Herald: check failed'),
        // PSR-3 level; Psr\Log\LogLevel is only a transitive dependency here.
        'error',
        'fa-exclamation-triangle',
      );
    }
  }

  public static function backlog(): ?\CRM_Utils_Check_Message {
    $cutoff = self::lastCompletedFlushStart();
    if ($cutoff === FALSE) {
      return NULL;
    }
    // Stuck means due before a flush run that has finished, so the cron interval is no backlog.
    $stuck = (int) \CRM_Core_DAO::singleValueQuery(
      'SELECT COUNT(*) FROM civicrm_herald_buffer
        WHERE parked_at IS NULL
          AND DATE_ADD(created_date, INTERVAL window_minutes MINUTE) < ' . ($cutoff === NULL ? 'NOW()' : '%1'),
      $cutoff === NULL ? [] : [1 => [$cutoff, 'String']],
    );
    if ($stuck === 0) {
      return NULL;
    }
    return new \CRM_Utils_Check_Message(
      self::BACKLOG,
      E::ts(
        '%1 buffered alert(s) were due before the last run of the job "Herald: Flush alert aggregation buffer" and are still waiting. The job is not delivering them.',
        [1 => $stuck],
      ),
      E::ts('Herald: buffered alerts not delivered'),
      'error',
      'fa-hourglass-end',
    );
  }

  /**
   * Start of the flush job's last finished run; NULL when no active job will ever
   * flush (every due row is stuck), FALSE while a run is in progress.
   */
  private static function lastCompletedFlushStart(): string|false|null {
    $job = \Civi\Api4\Job::get(FALSE)
      ->addSelect('last_run', 'last_run_end')
      ->addWhere('api_entity', '=', 'Job')
      ->addWhere('api_action', '=', 'herald_buffer_flush')
      ->addWhere('is_active', '=', TRUE)
      ->addWhere('domain_id', '=', 'current_domain')
      ->addOrderBy('last_run', 'DESC')
      ->execute()
      ->first();
    if ($job === NULL || ($job['last_run'] ?? NULL) === NULL) {
      return NULL;
    }
    $start = Cast::toString($job['last_run']);
    $end = Cast::toString($job['last_run_end'] ?? '');
    return $end !== '' && strcmp($end, $start) >= 0 ? $start : FALSE;
  }

  public static function deadLetter(): ?\CRM_Utils_Check_Message {
    $parked = \Civi\Api4\HeraldBufferedAlert::get(checkPermissions: FALSE)
      ->selectRowCount()
      ->addWhere('parked_at', 'IS NOT NULL')
      ->execute()
      ->count();
    if ($parked === 0) {
      return NULL;
    }
    return new \CRM_Utils_Check_Message(
      self::DEAD_LETTER,
      E::ts(
        '%1 alert(s) are parked in the dead letter. Inspect them under Administer » Herald » Parked alerts or with Herald.getParkedAlerts.',
        [1 => $parked],
      ),
      E::ts('Herald: parked alerts'),
      'warning',
      'fa-inbox',
    );
  }

}
