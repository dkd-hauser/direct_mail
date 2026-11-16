<?php

declare(strict_types=1);

namespace DirectMailTeam\DirectMail\Updates;

use DirectMailTeam\DirectMail\Scheduler\AnalyzeBounceMail;
use DirectMailTeam\DirectMail\Scheduler\MailFromDraft;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\DatabaseUpdatedPrerequisite;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;
use TYPO3\CMS\Scheduler\Service\TaskService;
use TYPO3\CMS\Scheduler\Task\AbstractTask;
use TYPO3\CMS\Scheduler\Task\TaskSerializer;

/**
 * Moves the parameters of the scheduler tasks of Direct Mail (and their subclasses) into the fields of the native
 * task types: the draft of "Mail from Draft" and the mailbox of "Analyze bounce mail".
 *
 * Tasks migrated by the core wizard "schedulerDatabaseStorageMigration" before the tasks were native task types
 * still have these values in the field "parameters" (JSON), the backend form only shows the fields.
 *
 * Extensions with own native task types can extend this wizard (own identifier, getTaskClasses()).
 */
#[UpgradeWizard('directMailSchedulerTaskFieldsMigration')]
class SchedulerTaskFieldsMigration implements UpgradeWizardInterface
{
    protected const TABLE_NAME = 'tx_scheduler_task';

    public function __construct(
        protected readonly ConnectionPool $connectionPool,
        protected readonly TaskSerializer $taskSerializer,
        protected readonly TaskService $taskService,
    ) {}

    /**
     * Returns the task classes to migrate, their subclasses are migrated as well
     *
     * @return list<class-string<AbstractTask>>
     */
    protected function getTaskClasses(): array
    {
        return [MailFromDraft::class, AnalyzeBounceMail::class];
    }

    public function getTitle(): string
    {
        return 'Direct Mail: Move the parameters of the scheduler tasks into the fields of the task types';
    }

    public function getDescription(): string
    {
        return 'The draft of the task "Mail from Draft" and the mailbox of the task "Analyze bounce mail" are stored '
            . 'in own fields since TYPO3 14. This wizard moves them from the JSON parameters of existing tasks.';
    }

    public function getPrerequisites(): array
    {
        return [DatabaseUpdatedPrerequisite::class];
    }

    public function updateNecessary(): bool
    {
        return $this->getRecordsToUpdate() !== [];
    }

    public function executeUpdate(): bool
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        foreach ($this->getRecordsToUpdate() as $uid => $fields) {
            $fields['parameters'] = null;
            $connection->update(self::TABLE_NAME, $fields, ['uid' => $uid]);
        }
        return true;
    }

    /**
     * Returns the fields to update of the tasks that still have parameters, keyed by the task uid: only tasks of
     * native task types (registered via TCA) having fields for their parameters
     *
     * @return array<int, array<string, mixed>>
     */
    protected function getRecordsToUpdate(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder->getRestrictions()->removeAll();
        $records = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $queryBuilder->expr()->neq('tasktype', $queryBuilder->createNamedParameter('')),
                $queryBuilder->expr()->isNotNull('parameters')
            )
            ->executeQuery()
            ->fetchAllAssociative();

        $updates = [];
        foreach ($records as $record) {
            $taskType = (string)$record['tasktype'];
            if (!$this->isTaskClassToMigrate($taskType) || !$this->taskService->isTaskTypeRegistered($taskType)) {
                continue;
            }
            $taskDetails = $this->taskService->getTaskDetailsFromTaskType($taskType);
            if (!($taskDetails['isNativeTask'] ?? false)) {
                continue;
            }
            try {
                $task = $this->taskSerializer->deserialize($record);
            } catch (\Throwable) {
                continue;
            }
            $fields = array_intersect_key($task->getTaskParameters(), array_flip($taskDetails['additionalFields'] ?? []));
            if ($fields !== []) {
                $updates[(int)$record['uid']] = $fields;
            }
        }
        return $updates;
    }

    protected function isTaskClassToMigrate(string $taskType): bool
    {
        foreach ($this->getTaskClasses() as $taskClass) {
            if (is_a($taskType, $taskClass, true)) {
                return true;
            }
        }
        return false;
    }
}
