<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Services\BackupService;
use App\Services\UpgradeService;
use Throwable;

/**
 * REQ-24.3 / REQ-R.4 -- the upgrade screen: what is pending, what is applied,
 * and an apply action that always stores a backup first.
 */
final class UpgradeController extends Controller
{
    public function __construct(
        private readonly UpgradeService $upgrades = new UpgradeService(),
    ) {
    }

    public function index(Request $request): void
    {
        $this->view('settings/upgrade', [
            'pending' => $this->upgrades->pendingCurrent(),
            'applied' => $this->upgrades->appliedCurrent(),
            'current' => $this->upgrades->currentMigration(),
            'totalFiles' => $this->upgrades->totalFiles(),
            'requiresBackup' => true,
        ]);
    }

    public function apply(Request $request): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0) ?: null;

        try {
            $result = $this->upgrades->applyCurrent(static function () use ($userId): array {
                return (new BackupService())->run('manual', $userId, 'Pre-upgrade backup');
            });
        } catch (Throwable $e) {
            // Nothing ran: the backup refused or failed before the first
            // migration statement. Say so plainly and leave the schema alone.
            Flash::set('danger', __('upgrade.backup_failed'));
            $this->redirect('/settings/upgrade');

            return;
        }

        if ($result['pending'] === []) {
            Flash::set('info', __('upgrade.nothing_pending'));
            $this->redirect('/settings/upgrade');

            return;
        }

        if ($result['failure'] !== null) {
            Flash::set('danger', strtr(__('upgrade.failed'), [
                '{migration}' => (string) ($result['failure']['migration'] ?? ''),
                '{error}' => (string) ($result['failure']['error'] ?? ''),
            ]));
            $this->redirect('/settings/upgrade');

            return;
        }

        Flash::set('success', strtr(__('upgrade.applied'), [
            '{count}' => (string) count($result['applied']),
            '{backup}' => (string) ($result['backup']['filename'] ?? ''),
        ]));
        $this->redirect('/settings/upgrade');
    }
}
