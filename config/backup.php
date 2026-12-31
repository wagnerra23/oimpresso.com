<?php

// O .env (segredos e APP_KEY) NÃO entra no zip: a APP_KEY e os segredos moram no Vaultwarden
// (RUNBOOK-backup-restauracao §2); zip vazado não pode levar a chave que abre o texto cifrado.
// Anexos de paciente/associação: os disks locais do Arquivos (documentos, fotos, PDFs), o vault
// (sensíveis) e o fiscal (XML/PDF de nota). Mesma raiz que config/filesystems.php (o config/ é
// carregado em ordem alfabética, então o env é lido aqui com o mesmo padrão). O nfe_certs (A1 +
// senha) e o cobranca (certificado e chave do banco) ficam fora como o .env: segredo mora no Vaultwarden.
$include = [
    public_path('uploads'),
    env('ARQUIVOS_DISK_ROOT', storage_path('app/arquivos')),
    env('ARQUIVOS_VAULT_ROOT', storage_path('app/vault')),
    storage_path('app/nfe-fiscal'),
    storage_path('app/public'),
    // Mídia das conversas do Whatsapp e documentos do Essentials: saíram do webroot para discos próprios
    // e ficaram sem cópia. Disco local novo entra aqui (BackupSegurancaTest cobra).
    storage_path('app/whatsapp-midia'),
    storage_path('app/essentials-privado'),
    // Auditoria que já saiu do banco e a lista dos selos: sem isto, o que foi arquivado não teria cópia.
    storage_path('app/auditoria'),
];

if (file_exists(base_path('custom_views'))) {
    $include[] = base_path('custom_views');
}

return [

    'backup' => [

        /*
         * The name of this application. You can use this name to monitor
         * the backups.
         */
        'name' => 'UltimatePOS',

        'source' => [

            'files' => [

                /*
                 * The list of directories and files that will be included in the backup.
                 */
                'include' => $include,

                /*
                 * These directories and files will be excluded from the backup.
                 *
                 * Directories used by the backup process will automatically be excluded.
                 */
                'exclude' => [
                    base_path('vendor'),
                    base_path('node_modules'),
                ],

                /*
                 * Determines if symlinks should be followed.
                 */
                'follow_links' => false,

                /*
                 * Determines if it should avoid unreadable folders.
                 */
                'ignore_unreadable_directories' => false,

                /*
                 * This path is used to make directories in resulting zip-file relative
                 * Set to `null` to include complete absolute path
                 * Example: base_path()
                 */
                'relative_path' => null,
            ],

            /*
             * The names of the connections to the databases that should be backed up
             * MySQL, PostgreSQL, SQLite and Mongo databases are supported.
             *
             * The content of the database dump may be customized for each connection
             * by adding a 'dump' key to the connection settings in config/database.php.
             * E.g.
             * 'mysql' => [
             *       ...
             *      'dump' => [
             *           'excludeTables' => [
             *                'table_to_exclude_from_backup',
             *                'another_table_to_exclude'
             *            ]
             *       ],
             * ],
             *
             * If you are using only InnoDB tables on a MySQL server, you can
             * also supply the useSingleTransaction option to avoid table locking.
             *
             * E.g.
             * 'mysql' => [
             *       ...
             *      'dump' => [
             *           'useSingleTransaction' => true,
             *       ],
             * ],
             *
             * For a complete list of available customization options, see https://github.com/spatie/db-dumper
             */
            'databases' => [
                'mysql',
            ],
        ],

        /*
         * The database dump can be compressed to decrease diskspace usage.
         *
         * Out of the box Laravel-backup supplies
         * Spatie\DbDumper\Compressors\GzipCompressor::class.
         *
         * You can also create custom compressor. More info on that here:
         * https://github.com/spatie/db-dumper#using-compression
         *
         * If you do not want any compressor at all, set it to null.
         */
        'database_dump_compressor' => null,

        /*
         * The file extension used for the database dump files.
         *
         * If not specified, the file extension will be .archive for MongoDB and .sql for all other databases
         * The file extension should be specified without a leading .
         */
        'database_dump_file_extension' => '',

        'destination' => [

            /*
             * The filename prefix used for the backup zip file.
             */
            'filename_prefix' => '',

            /*
             * The disk names on which the backups will be stored.
             */
            // Um ou mais discos, separados por vírgula. O primeiro é o da tela; ponha um fora do servidor.
            'disks' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISK', 'local'))))),
        ],

        /*
         * The directory where the temporary files will be stored.
         */
        'temporary_directory' => storage_path('app/backup-temp'),

        /*
         * The password to be used for archive encryption.
         * Set to `null` to disable encryption.
         */
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),

        /*
         * The encryption algorithm to be used for archive encryption.
         * You can set it to `null` or `false` to disable encryption.
         *
         * When set to 'default', we'll use ZipArchive::EM_AES_256 if it is
         * available on your system.
         */
        'encryption' => 'default',
    ],

    /*
     * You can get notified when specific events occur. Out of the box you can use 'mail' and 'slack'.
     * For Slack you need to install laravel/slack-notification-channel.
     *
     * You can also use your own notification classes, just make sure the class is named after one of
     * the `Spatie\Backup\Notifications\Notifications` classes.
     */
    'notifications' => [

        // ⚠️ AS DE SUCESSO NÃO TÊM CANAL — e isso é o conserto de um defeito, não zelo.
        //
        // O mecanismo, lido no vendor (não inferido): BackupJob.php:357 dispara
        // `event(new BackupWasSuccessful(...))` DENTRO do `try` de
        // Commands/BackupCommand.php (try na 56, `return SUCCESS` na 103). O canal
        // `mail` levanta exceção, o `catch` da 104 a converte e o comando devolve
        // `FAILURE` na 125. Ou seja: com o SMTP fora do ar, um backup que DEU CERTO
        // sai com exit 1 — e o alarme noturno passa a ser sobre o e-mail, não sobre o
        // backup.
        //
        // Medido em produção 2026-09-22: o zip do dia estava lá (01:30, 260 MB, com o
        // MySQL dentro) e mesmo assim o log registrava
        // `Scheduled command [... backup:run] failed with exit code [1]`. São 694
        // falhas `535` desde 2026-06-21, TODAS às 01h (233) e 09h (43) — ou seja, só
        // este caminho e o do `backup:monitor`; nenhuma é de e-mail de usuário.
        //
        // Notificar SUCESSO por e-mail não tem destinatário real (ninguém recebe há 3
        // meses) e custa transformar o veredito do comando numa pergunta sobre SMTP.
        // As de FALHA seguem em `mail` de propósito: quando a credencial for
        // corrigida, o alarme volta sozinho, sem tocar neste arquivo.
        //
        // ⚠️ Isto NÃO conserta o SMTP. A credencial (`smtpi.kinghost.net`, usuário
        // `no-reply@wr2.com.br`) é rotação humana — ver memory/_INDEX-SECRETS.md.
        // Enquanto ela estiver quebrada, uma falha REAL de backup continua sem e-mail;
        // o que muda é que ela volta a ser distinguível de uma bem-sucedida.
        'notifications' => [
            \Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification::class => ['mail'],
            \Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification::class => ['mail'],
            \Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification::class => ['mail'],
            \Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification::class => [],
            \Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification::class => [],
            \Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification::class => [],
        ],

        /*
         * Here you can specify the notifiable to which the notifications should be sent. The default
         * notifiable will use the variables specified in this config file.
         */
        'notifiable' => \Spatie\Backup\Notifications\Notifiable::class,

        'mail' => [
            // env() retorna string vazia (nao null) quando a chave existe vazia no .env,
            // entao o default do segundo arg nao eh usado. spatie/laravel-backup ^10 valida
            // que isso eh email valido na bootstrap dos providers e fail-fast travaria
            // qualquer `php artisan ...`. Usar `?:` cai pro default tambem em string vazia.
            'to' => env('BACKUP_NOTIFICATION_MAIL_TO') ?: (env('MAIL_FROM_ADDRESS') ?: 'hello@example.com'),

            'from' => [
                'address' => env('MAIL_FROM_ADDRESS') ?: 'hello@example.com',
                'name' => env('MAIL_FROM_NAME') ?: 'Example',
            ],
        ],

        'slack' => [
            'webhook_url' => '',

            /*
             * If this is set to null the default channel of the webhook will be used.
             */
            'channel' => null,

            'username' => null,

            'icon' => null,

        ],

        'discord' => [
            'webhook_url' => '',

            /*
             * If this is an empty string, the name field on the webhook will be used.
             */
            'username' => '',

            /*
             * If this is an empty string, the avatar on the webhook will be used.
             */
            'avatar_url' => '',
        ],
    ],

    /*
     * Here you can specify which backups should be monitored.
     * If a backup does not meet the specified requirements the
     * UnHealthyBackupWasFound event will be fired.
     */
    'monitor_backups' => [
        [
            // A mesma pasta de `backup.name`. Era APP_NAME, vazio em produção: vigiava public/uploads inteiro.
            'name' => 'UltimatePOS',
            // spatie/laravel-backup v10 exige array de disks (era string em v8)
            'disks' => array_values(array_filter(array_map('trim', explode(',', (string) env('BACKUP_DISK', 'local'))))),
            'health_checks' => [
                \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class => 1,
                \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes::class => 20000, // 6 zips de 1,1 GB = 6,6 GB em 2026-12; 5000 dava alarme todo dia
            ],
        ],

        /*
        [
            'name' => 'name of the second app',
            'disks' => ['local', 's3'],
            'health_checks' => [
                \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class => 1,
                \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes::class => 5000,
            ],
        ],
        */
    ],

    /*
     * Hora do `backup:run` diário. Uma fonte só: o Kernel agenda por ela e a tela /backup
     * decide por ela se um zip é "Agendado" ou "Manual".
     */
    'agendado_as' => '01:30',

    'cleanup' => [
        /*
         * The strategy that will be used to cleanup old backups. The default strategy
         * will keep all backups for a certain amount of days. After that period only
         * a daily backup will be kept. After that period only weekly backups will
         * be kept and so on.
         *
         * No matter how you configure it the default strategy will never
         * delete the newest backup.
         */
        'strategy' => \App\Backup\Cleanup\KeepLatestBackups::class,

        'default_strategy' => [

            /*
             * The number of days for which backups must be kept.
             */
            'keep_all_backups_for_days' => 7,

            /*
             * The number of days for which daily backups must be kept.
             */
            'keep_daily_backups_for_days' => 16,

            /*
             * The number of weeks for which one weekly backup must be kept.
             */
            'keep_weekly_backups_for_weeks' => 8,

            /*
             * The number of months for which one monthly backup must be kept.
             */
            'keep_monthly_backups_for_months' => 4,

            /*
             * The number of years for which one yearly backup must be kept.
             */
            'keep_yearly_backups_for_years' => 2,

            /*
             * After cleaning up the backups remove the oldest backup until
             * this amount of megabytes has been reached.
             */
            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],
    ],

    /*
     * US-BKP-001 — a empresa exporta os próprios dados (um CSV por tabela, num zip).
     * Não é o dump do banco inteiro acima (esse segue só superadmin).
     * Default false: nada é exposto até [W] ligar. Toggle: BACKUP_EXPORTACAO_EMPRESA=true.
     * Lista de tabelas e exclusões confirmada por [W] em 2026-10-27; mora em
     * App\Backup\ExportacaoEmpresa\TabelasDaEmpresa.
     */
    'exportacao_empresa' => [
        'enabled' => (bool) env('BACKUP_EXPORTACAO_EMPRESA', false),
        'disco' => env('BACKUP_EXPORTACAO_EMPRESA_DISCO', 'copias_da_empresa'),
        'horas_validade' => (int) env('BACKUP_EXPORTACAO_EMPRESA_HORAS', 24),
    ],

    // Onde quem entrega a cópia para outro servidor anota o último arquivo levado inteiro (scripts/infra/backup-externo-servir.sh).
    'copia_de_fora' => storage_path('app/copia-de-fora.txt'),

    // Onde quem recebe a cópia das sessões do WhatsApp anota a última (scripts/infra/whatsmeow-copia-receber.sh).
    'whatsmeow_de_fora' => storage_path('app/whatsmeow-copia.txt'),

    // O combinado para uma parada: quanto de dado se aceita perder e em quanto tempo o sistema volta.
    // `backup:ensaiar --conexao` mede e avisa quando passa.
    'objetivo' => [
        'perda_horas' => (int) env('BACKUP_OBJETIVO_PERDA_HORAS', 24),
        'parada_horas' => (int) env('BACKUP_OBJETIVO_PARADA_HORAS', 4),
    ],

];
