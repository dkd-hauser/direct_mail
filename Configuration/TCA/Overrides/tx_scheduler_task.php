<?php

use DirectMailTeam\DirectMail\Scheduler\AnalyzeBounceMail;
use DirectMailTeam\DirectMail\Scheduler\DirectmailScheduler;
use DirectMailTeam\DirectMail\Scheduler\MailFromDraft;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') || die();

// Scheduler tasks of Direct Mail as native task types (registration via TCA since TYPO3 14)
$ll = 'LLL:EXT:direct_mail/Resources/Private/Language/locallang_mod2-6.xlf:';

ExtensionManagementUtility::addTCAcolumns(
    'tx_scheduler_task',
    [
        // Drafts of Direct Mail: type 2 (internal page) and 3 (external URL)
        'tx_directmail_draft' => [
            'label' => $ll . 'scheduler.mailFromDraft.draft',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'foreign_table' => 'sys_dmail',
                // ORDER BY without {#...}: FormEngine only splits off an ORDER BY with unquoted identifiers
                'foreign_table_where' => 'AND {#sys_dmail}.{#type} IN (2, 3) ORDER BY sys_dmail.subject',
                'minitems' => 1,
                'maxitems' => 1,
            ],
        ],
        'tx_directmail_bounce_server' => [
            'label' => $ll . 'scheduler.bounceMail.server',
            'description' => $ll . 'scheduler.bounceMail.csh.server',
            'config' => [
                'type' => 'input',
                'size' => 30,
                'required' => true,
            ],
        ],
        'tx_directmail_bounce_port' => [
            'label' => $ll . 'scheduler.bounceMail.port',
            'description' => $ll . 'scheduler.bounceMail.csh.port',
            'config' => [
                'type' => 'number',
                'size' => 10,
                'required' => true,
            ],
        ],
        'tx_directmail_bounce_user' => [
            'label' => $ll . 'scheduler.bounceMail.user',
            'description' => $ll . 'scheduler.bounceMail.csh.user',
            'config' => [
                'type' => 'input',
                'size' => 30,
            ],
        ],
        // The password is needed in plain text to log in to the mailbox
        'tx_directmail_bounce_password' => [
            'label' => $ll . 'scheduler.bounceMail.password',
            'description' => $ll . 'scheduler.bounceMail.csh.password',
            'config' => [
                'type' => 'password',
                'hashed' => false,
                'size' => 30,
            ],
        ],
        'tx_directmail_bounce_service' => [
            'label' => $ll . 'scheduler.bounceMail.service',
            'description' => $ll . 'scheduler.bounceMail.csh.service',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => 'IMAP', 'value' => 'imap'],
                    ['label' => 'POP3', 'value' => 'pop3'],
                ],
                'default' => 'imap',
            ],
        ],
        'tx_directmail_bounce_max_processed' => [
            'label' => $ll . 'scheduler.bounceMail.maxProcessed',
            'description' => $ll . 'scheduler.bounceMail.csh.maxProcessed',
            'config' => [
                'type' => 'number',
                'size' => 10,
            ],
        ],
    ]
);

$tasks = [
    DirectmailScheduler::class => [
        'label' => 'Direct Mail: Mailing Queue',
        'description' => 'This task invokes dmailer in order to process queued messages.',
        'fields' => '',
    ],
    MailFromDraft::class => [
        'label' => 'Direct Mail: Create Mail from Draft',
        'description' => 'This task allows you to select a DirectMail draft that gets copied and then sent to the. '
            . 'This allows automatic (periodic) sending of the same TYPO3 page.',
        'fields' => 'tx_directmail_draft,',
    ],
    AnalyzeBounceMail::class => [
        'label' => 'Direct Mail: Analyze bounce mail',
        'description' => 'This task will get bounce mail from the configured mailbox',
        'fields' => 'tx_directmail_bounce_server, tx_directmail_bounce_port, tx_directmail_bounce_user, '
            . 'tx_directmail_bounce_password, tx_directmail_bounce_service, tx_directmail_bounce_max_processed,',
    ],
];
foreach ($tasks as $className => $task) {
    ExtensionManagementUtility::addRecordType(
        [
            'label' => $task['label'],
            'description' => $task['description'],
            'value' => $className,
            'icon' => 'mimetypes-x-tx_scheduler_task_group',
            'group' => 'direct_mail',
        ],
        '
            --div--;core.form.tabs:general,
                tasktype,
                task_group,
                description,
                ' . $task['fields'] . '
            --div--;core.form.tabs:timing,
                --palette--;;execution,
            --div--;core.form.tabs:access,
                disable,
            --div--;core.form.tabs:extended,',
        [],
        '',
        'tx_scheduler_task'
    );
}
