<?php
declare(strict_types=1);

const MAX_OUTGOING_ATTACHMENTS = 10;
const MAX_OUTGOING_ATTACHMENT_BYTES = 8388608;
const MAX_OUTGOING_TOTAL_ATTACHMENT_BYTES = 20971520;
const OUTGOING_YEAR_RANGE = 10;
const RECORD_PRIORITIES = [
    'urgent' => 'Urgent',
    'not_urgent' => 'Not urgent',
    'confidential' => 'Confidential',
];
const OUTGOING_DOCUMENT_TYPES = [
    '1ST INDORSEMENT',
    '2ND INDORSEMENT',
    'ACTIVITY PROPOSAL',
    'AMENDED ORDER',
    'APPLICATION',
    'APPLICATION FOR LEAVE',
    'CERTIFICATE OF FINALITY',
    'CONVERSION',
    'COPY FURNISH',
    'DESIGN/ACTIVITY PROPOSAL',
    'ENDORSEMENT/INDORSEMENT',
    'LAND TRANSFER CLEARANCE',
    'LETTER',
    'MEMORANDUM',
    'NOTICE',
    'NOTICE OF MEETING',
    'ORDER',
    'PROJECT PROPOSAL',
    'RESOLUTION',
    'SPECIAL ORDER',
    'TRANSMITTAL',
    'TRAVEL ORDER',
];
const INCOMING_FINAL_OFFICES = [
    'GSS',
    'CASHIERING',
    'BUDGET',
    'ACCOUNTING',
    'PERSONNEL',
    'PLANNING',
    'RIO',
    'RECORDS',
];
const INCOMING_ACCOUNT_ROLES = [
    'incoming_records' => 'Records Office',
    'incoming_ord' => 'ORD',
    'incoming_arda' => 'ARDA',
    'incoming_ardo' => 'ARDO',
    'incoming_rcao' => 'RCAO',
    'incoming_ltid' => 'LTID',
    'incoming_lsd' => 'LSD',
];
const INCOMING_ROUTE_STEPS = [
    'Records Office' => ['ORD'],
    'ORD' => ['ARDA', 'ARDO'],
    'ARDA' => ['ARBDSP', 'RCAO'],
    'ARDO' => ['LTID', 'LSD'],
    'RCAO' => INCOMING_FINAL_OFFICES,
    'ARBDSP' => [],
    'LTID' => [],
    'LSD' => [],
];

function incoming_account_office(?array $account): ?string
{
    if ($account === null) {
        return null;
    }
    return INCOMING_ACCOUNT_ROLES[(string) ($account['role'] ?? '')] ?? null;
}

function is_incoming_account_role(mixed $role): bool
{
    return is_string($role) && isset(INCOMING_ACCOUNT_ROLES[$role]);
}

function account_role_label(string $role): string
{
    if ($role === 'admin') {
        return 'Administrator';
    }
    if ($role === 'outgoing') {
        return 'Outgoing';
    }
    if (isset(INCOMING_ACCOUNT_ROLES[$role])) {
        return $role === 'incoming_records'
            ? 'Incoming'
            : INCOMING_ACCOUNT_ROLES[$role];
    }
    return $role;
}

function can_use_office_chat(?array $account): bool
{
    return $account !== null
        && ($account['role'] === 'outgoing' || is_incoming_account_role($account['role']));
}

function database_configuration(): array
{
    $configuration = require __DIR__ . '/database.config.example.php';
    $localConfigurationPath = __DIR__ . '/database.config.php';
    if (is_file($localConfigurationPath)) {
        $localConfiguration = require $localConfigurationPath;
        if (!is_array($localConfiguration)) {
            throw new RuntimeException('database.config.php must return a configuration array.');
        }
        $configuration = array_replace($configuration, $localConfiguration);
    }

    foreach (['host', 'database', 'username', 'password'] as $setting) {
        if (!isset($configuration[$setting]) || !is_string($configuration[$setting])) {
            throw new RuntimeException('The MySQL ' . $setting . ' setting must be a string.');
        }
    }

    if (preg_match('/^[A-Za-z0-9_]+$/', $configuration['database']) !== 1) {
        throw new RuntimeException('The MySQL database name contains invalid characters.');
    }

    return $configuration;
}

function application_database(): PDO
{
    $configuration = database_configuration();
    $database = new PDO(
        'mysql:host=' . $configuration['host']
            . ';dbname=' . $configuration['database']
            . ';charset=utf8mb4',
        $configuration['username'],
        $configuration['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS accounts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(32) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(32) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY accounts_username_unique (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $accountRoleColumn = $database->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'accounts' AND COLUMN_NAME = 'role'"
    )->fetchColumn();
    if (is_string($accountRoleColumn) && strpos($accountRoleColumn, 'enum(') === 0) {
        $database->exec('ALTER TABLE accounts MODIFY role VARCHAR(32) NOT NULL');
    }
    $database->exec("UPDATE accounts SET role = 'incoming_records' WHERE role = 'incoming'");
    $database->exec(
        'CREATE TABLE IF NOT EXISTS office_messages (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sender_id INT UNSIGNED NOT NULL,
            recipient_id INT UNSIGNED NOT NULL,
            message_text VARCHAR(2000) NOT NULL,
            sent_at DATETIME NOT NULL,
            read_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY office_messages_pair (sender_id, recipient_id, id),
            KEY office_messages_recipient_pair (recipient_id, sender_id, id),
            CONSTRAINT office_messages_sender_fk
                FOREIGN KEY (sender_id) REFERENCES accounts (id) ON DELETE CASCADE,
            CONSTRAINT office_messages_recipient_fk
                FOREIGN KEY (recipient_id) REFERENCES accounts (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $chatReadAtColumn = $database->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'office_messages\' AND COLUMN_NAME = :column_name'
    );
    $chatReadAtColumn->execute(['column_name' => 'read_at']);
    if ((int) $chatReadAtColumn->fetchColumn() === 0) {
        $database->exec('ALTER TABLE office_messages ADD COLUMN read_at DATETIME NULL');
    }
    $database->exec(
        'CREATE TABLE IF NOT EXISTS outgoing_records (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            account_id INT UNSIGNED NOT NULL,
            book_number TINYINT UNSIGNED NOT NULL,
            record_number VARCHAR(100) NOT NULL,
            record_year SMALLINT UNSIGNED NOT NULL,
            source_origin VARCHAR(200) NOT NULL,
            priority VARCHAR(20) NOT NULL DEFAULT \'not_urgent\',
            location_type VARCHAR(200) NOT NULL,
            location_details VARCHAR(200) NOT NULL,
            delivery_method VARCHAR(500) NOT NULL,
            delivery_details TEXT NOT NULL,
            tdoc VARCHAR(200) NOT NULL,
            addressee VARCHAR(200) NOT NULL,
            date_sent DATE NOT NULL,
            subject_matter TEXT NOT NULL,
            action_unit VARCHAR(200) NOT NULL DEFAULT \'\',
            remarks VARCHAR(2000) NOT NULL DEFAULT \'\',
            released_by VARCHAR(200) NOT NULL DEFAULT \'\',
            letter_date DATE NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY outgoing_records_account_created (account_id, created_at, id),
            CONSTRAINT outgoing_records_account_fk
                FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    foreach ([
        'priority' => "ALTER TABLE outgoing_records ADD COLUMN priority VARCHAR(20) NOT NULL DEFAULT 'not_urgent'",
        'action_unit' => "ALTER TABLE outgoing_records ADD COLUMN action_unit VARCHAR(200) NOT NULL DEFAULT ''",
        'remarks' => "ALTER TABLE outgoing_records ADD COLUMN remarks VARCHAR(2000) NOT NULL DEFAULT ''",
        'released_by' => "ALTER TABLE outgoing_records ADD COLUMN released_by VARCHAR(200) NOT NULL DEFAULT ''",
    ] as $columnName => $alterSql) {
        $columnCheck = $database->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'outgoing_records\' AND COLUMN_NAME = :column_name'
        );
        $columnCheck->execute(['column_name' => $columnName]);
        if ((int) $columnCheck->fetchColumn() === 0) {
            $database->exec($alterSql);
        }
    }
    $locationTypeColumn = $database->query(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'outgoing_records'
           AND COLUMN_NAME = 'location_type'"
    )->fetchColumn();
    if (is_string($locationTypeColumn) && strpos($locationTypeColumn, 'enum(') === 0) {
        $database->exec(
            'ALTER TABLE outgoing_records
             MODIFY location_type VARCHAR(200) NOT NULL'
        );
    }
    $deliveryMethodColumn = $database->query(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'outgoing_records'
           AND COLUMN_NAME = 'delivery_method'"
    )->fetchColumn();
    if (is_string($deliveryMethodColumn) && strpos($deliveryMethodColumn, 'enum(') === 0) {
        $database->exec(
            'ALTER TABLE outgoing_records
             MODIFY delivery_method VARCHAR(500) NOT NULL'
        );
    }
    $deliveryDetailsColumn = $database->query(
        "SELECT DATA_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'outgoing_records'
           AND COLUMN_NAME = 'delivery_details'"
    )->fetchColumn();
    if (is_string($deliveryDetailsColumn) && $deliveryDetailsColumn !== 'text') {
        $database->exec('ALTER TABLE outgoing_records MODIFY delivery_details TEXT NOT NULL');
    }
    $database->exec(
        'CREATE TABLE IF NOT EXISTS outgoing_images (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            record_id BIGINT UNSIGNED NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(127) NOT NULL,
            image_data MEDIUMBLOB NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY outgoing_images_record_id (record_id),
            CONSTRAINT outgoing_images_record_fk
                FOREIGN KEY (record_id) REFERENCES outgoing_records (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS incoming_records (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            account_id INT UNSIGNED NOT NULL,
            book_number TINYINT UNSIGNED NOT NULL,
            record_number VARCHAR(100) NOT NULL,
            record_year SMALLINT UNSIGNED NOT NULL,
            source_origin VARCHAR(200) NOT NULL,
            priority VARCHAR(20) NOT NULL DEFAULT \'not_urgent\',
            location_type VARCHAR(200) NOT NULL,
            location_details VARCHAR(200) NOT NULL,
            delivery_method VARCHAR(500) NOT NULL,
            delivery_details TEXT NOT NULL,
            tdoc VARCHAR(200) NOT NULL,
            addressee VARCHAR(200) NOT NULL,
            date_sent DATE NOT NULL,
            subject_matter TEXT NOT NULL,
            action_unit VARCHAR(200) NOT NULL DEFAULT \'\',
            remarks VARCHAR(2000) NOT NULL DEFAULT \'\',
            released_by VARCHAR(200) NOT NULL DEFAULT \'\',
            letter_date DATE NOT NULL,
            current_office VARCHAR(64) NOT NULL DEFAULT \'Records Office\',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY incoming_records_book_number_unique (book_number, record_number, record_year),
            KEY incoming_records_account_created (account_id, created_at, id),
            KEY incoming_records_current_office (current_office, id),
            CONSTRAINT incoming_records_account_fk
                FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $incomingPriorityColumn = $database->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'incoming_records\' AND COLUMN_NAME = :column_name'
    );
    $incomingPriorityColumn->execute(['column_name' => 'priority']);
    if ((int) $incomingPriorityColumn->fetchColumn() === 0) {
        $database->exec(
            "ALTER TABLE incoming_records ADD COLUMN priority VARCHAR(20) NOT NULL DEFAULT 'not_urgent'"
        );
    }
    $database->exec(
        'CREATE TABLE IF NOT EXISTS incoming_images (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            record_id BIGINT UNSIGNED NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(127) NOT NULL,
            image_data MEDIUMBLOB NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY incoming_images_record_id (record_id),
            CONSTRAINT incoming_images_record_fk
                FOREIGN KEY (record_id) REFERENCES incoming_records (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS incoming_routes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            record_id BIGINT UNSIGNED NOT NULL,
            from_office VARCHAR(64) NOT NULL,
            to_office VARCHAR(64) NOT NULL,
            action_taken VARCHAR(2000) NOT NULL DEFAULT \'\',
            account_id INT UNSIGNED NOT NULL,
            routed_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY incoming_routes_record_id (record_id, id),
            CONSTRAINT incoming_routes_record_fk
                FOREIGN KEY (record_id) REFERENCES incoming_records (id) ON DELETE CASCADE,
            CONSTRAINT incoming_routes_account_fk
                FOREIGN KEY (account_id) REFERENCES accounts (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $incomingRouteActionCheck = $database->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'incoming_routes'
           AND COLUMN_NAME = 'action_taken'"
    );
    if ((int) $incomingRouteActionCheck->fetchColumn() === 0) {
        $database->exec(
            "ALTER TABLE incoming_routes ADD COLUMN action_taken VARCHAR(2000) NOT NULL DEFAULT '' AFTER to_office"
        );
    }
    $database->exec(
        'CREATE TABLE IF NOT EXISTS incoming_comments (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            record_id BIGINT UNSIGNED NOT NULL,
            account_id INT UNSIGNED NOT NULL,
            comment_text VARCHAR(2000) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY incoming_comments_record_id (record_id, id),
            CONSTRAINT incoming_comments_record_fk
                FOREIGN KEY (record_id) REFERENCES incoming_records (id) ON DELETE CASCADE,
            CONSTRAINT incoming_comments_account_fk
                FOREIGN KEY (account_id) REFERENCES accounts (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $attachmentMimeColumn = $database->query(
        "SELECT COLUMN_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'outgoing_images'
           AND COLUMN_NAME = 'mime_type'"
    )->fetchColumn();
    if (is_string($attachmentMimeColumn) && strpos($attachmentMimeColumn, 'enum(') === 0) {
        $database->exec(
            'ALTER TABLE outgoing_images
             MODIFY mime_type VARCHAR(127) NOT NULL'
        );
    }
    return $database;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_is_valid(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function flash_message(string $message, string $kind = 'error'): void
{
    $_SESSION['flash_message'] = ['message' => $message, 'kind' => $kind];
}

function redirect_to(string $query = ''): never
{
    $location = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    if ($query !== '') {
        $location .= '?' . $query;
    }
    header('Location: ' . $location, true, 303);
    exit;
}

function normalized_username(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $username = strtolower(trim($value));
    return preg_match('/^(?=.{3,32}$)[a-z0-9]+(?:[._-][a-z0-9]+)*$/', $username) === 1
        ? $username
        : null;
}

function valid_password(mixed $value): bool
{
    return is_string($value) && strlen($value) >= 8 && strlen($value) <= 128;
}

function find_account(PDO $database, string $username): ?array
{
    $statement = $database->prepare(
        'SELECT id, username, password_hash, role, created_at
         FROM accounts
         WHERE username = :username
         LIMIT 1'
    );
    $statement->execute(['username' => $username]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($account) ? $account : null;
}

function current_account(PDO $database): ?array
{
    $accountId = (int) ($_SESSION['account_id'] ?? 0);
    if ($accountId <= 0) {
        return null;
    }

    $statement = $database->prepare(
        'SELECT id, username, role, created_at FROM accounts WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $accountId]);
    $account = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($account) ? $account : null;
}

function list_accounts(PDO $database): array
{
    $statement = $database->query(
        'SELECT id, username, role, created_at
         FROM accounts
         ORDER BY created_at DESC, id DESC'
    );
    return $statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);
}

function list_chat_contacts(PDO $database, int $accountId): array
{
    $officeRoles = array_merge(['outgoing'], array_keys(INCOMING_ACCOUNT_ROLES));
    $roleParameterNames = array_map(
        static fn (int $index): string => 'role_' . $index,
        array_keys($officeRoles)
    );
    $rolePlaceholders = implode(', ', array_map(
        static fn (string $name): string => ':' . $name,
        $roleParameterNames
    ));
    $statement = $database->prepare(
        'SELECT accounts.id, accounts.username, accounts.role,
                COALESCE(latest_messages.latest_message_id, 0) AS latest_message_id
         FROM accounts
         LEFT JOIN (
             SELECT participants.contact_id, MAX(participants.message_id) AS latest_message_id
             FROM (
                 SELECT sender_id AS contact_id, id AS message_id
                 FROM office_messages
                 WHERE recipient_id = :message_recipient_id
                 UNION ALL
                 SELECT recipient_id AS contact_id, id AS message_id
                 FROM office_messages
                 WHERE sender_id = :message_sender_id
             ) participants
             GROUP BY participants.contact_id
         ) latest_messages ON latest_messages.contact_id = accounts.id
         WHERE accounts.id <> :account_id
           AND accounts.role IN (' . $rolePlaceholders . ')
         ORDER BY COALESCE(latest_messages.latest_message_id, 0) DESC,
                  accounts.role, accounts.username'
    );
    $statement->execute(array_merge(
        [
            'message_recipient_id' => $accountId,
            'message_sender_id' => $accountId,
            'account_id' => $accountId,
        ],
        array_combine($roleParameterNames, $officeRoles)
    ));
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function find_chat_contact(PDO $database, int $accountId, int $contactId): ?array
{
    if ($contactId <= 0 || $contactId === $accountId) {
        return null;
    }
    $officeRoles = array_merge(['outgoing'], array_keys(INCOMING_ACCOUNT_ROLES));
    $rolePlaceholders = implode(',', array_fill(0, count($officeRoles), '?'));
    $statement = $database->prepare(
        'SELECT id, username, role
         FROM accounts
         WHERE id = ?
           AND id <> ?
           AND role IN (' . $rolePlaceholders . ')
         LIMIT 1'
    );
    $statement->execute(array_merge([$contactId, $accountId], $officeRoles));
    $contact = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($contact) ? $contact : null;
}

function list_chat_messages(PDO $database, int $accountId, int $contactId): array
{
    $statement = $database->prepare(
        'SELECT id, sender_id, recipient_id, message_text, sent_at
         FROM (
             SELECT id, sender_id, recipient_id, message_text, sent_at
             FROM office_messages
             WHERE (sender_id = :sender_id AND recipient_id = :recipient_id)
                OR (sender_id = :recipient_id_reverse AND recipient_id = :sender_id_reverse)
             ORDER BY id DESC
             LIMIT 250
         ) recent_messages
         ORDER BY id ASC'
    );
    $statement->execute([
        'sender_id' => $accountId,
        'recipient_id' => $contactId,
        'recipient_id_reverse' => $contactId,
        'sender_id_reverse' => $accountId,
    ]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function list_chat_messages_after(PDO $database, int $accountId, int $contactId, int $afterId): array
{
    $statement = $database->prepare(
        'SELECT id, sender_id, recipient_id, message_text, sent_at
         FROM office_messages
         WHERE id > :after_id
           AND (
               (sender_id = :sender_id AND recipient_id = :recipient_id)
               OR (sender_id = :recipient_id_reverse AND recipient_id = :sender_id_reverse)
           )
         ORDER BY id ASC
         LIMIT 100'
    );
    $statement->execute([
        'after_id' => $afterId,
        'sender_id' => $accountId,
        'recipient_id' => $contactId,
        'recipient_id_reverse' => $contactId,
        'sender_id_reverse' => $accountId,
    ]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function mark_chat_messages_read(
    PDO $database,
    int $accountId,
    int $contactId,
    ?int $afterMessageId = null,
    ?int $throughMessageId = null
): void
{
    $messageStart = $afterMessageId === null ? '' : ' AND id > :after_message_id';
    $messageLimit = $throughMessageId === null ? '' : ' AND id <= :through_message_id';
    $statement = $database->prepare(
        'UPDATE office_messages
         SET read_at = :read_at
         WHERE recipient_id = :recipient_id
           AND sender_id = :sender_id
           AND read_at IS NULL'
         . $messageStart
         . $messageLimit
    );
    $parameters = [
        'read_at' => gmdate('Y-m-d H:i:s'),
        'recipient_id' => $accountId,
        'sender_id' => $contactId,
    ];
    if ($afterMessageId !== null) {
        $parameters['after_message_id'] = $afterMessageId;
    }
    if ($throughMessageId !== null) {
        $parameters['through_message_id'] = $throughMessageId;
    }
    $statement->execute($parameters);
}

function list_unread_chat_threads(PDO $database, int $accountId): array
{
    $statement = $database->prepare(
        'SELECT messages.sender_id AS contact_id,
                accounts.username,
                accounts.role,
                COUNT(*) AS unread_count,
                MAX(messages.id) AS latest_message_id
         FROM office_messages messages
         INNER JOIN accounts ON accounts.id = messages.sender_id
         WHERE messages.recipient_id = :account_id
           AND messages.read_at IS NULL
         GROUP BY messages.sender_id, accounts.username, accounts.role
         ORDER BY latest_message_id DESC'
    );
    $statement->execute(['account_id' => $accountId]);
    $threads = $statement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($threads as &$thread) {
        $thread['office_label'] = account_role_label((string) $thread['role']);
    }
    unset($thread);
    return $threads;
}

function list_incoming_records(PDO $database, string $office, bool $showAll = false, ?int $year = null): array
{
    $statement = $database->prepare(
        'SELECT r.*
         FROM incoming_records r
         WHERE (
             :show_all = 1
             OR r.current_office = :current_office
             OR EXISTS (
                 SELECT 1
                 FROM incoming_routes history
                 WHERE history.record_id = r.id
                   AND (
                       history.from_office = :route_from_office
                       OR history.to_office = :route_to_office
                   )
             )
         )
           AND (:filter_year IS NULL OR r.record_year = :record_year)
         ORDER BY r.created_at DESC, r.id DESC
         LIMIT 100'
    );
    $statement->execute([
        'show_all' => $showAll || $office === 'Records Office' ? 1 : 0,
        'current_office' => $office,
        'route_from_office' => $office,
        'route_to_office' => $office,
        'filter_year' => $year,
        'record_year' => $year,
    ]);
    $records = $statement->fetchAll(PDO::FETCH_ASSOC);
    if ($records === []) {
        return [];
    }
    $recordIds = array_map(static fn (array $record): int => (int) $record['id'], $records);
    $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
    $routeStatement = $database->prepare(
        'SELECT r.record_id, r.from_office, r.to_office, r.action_taken, r.routed_at, a.username AS routed_by
         FROM incoming_routes r
         INNER JOIN accounts a ON a.id = r.account_id
         WHERE r.record_id IN (' . $placeholders . ')
         ORDER BY r.record_id, r.id'
    );
    $routeStatement->execute($recordIds);
    $routesByRecord = [];
    foreach ($routeStatement->fetchAll(PDO::FETCH_ASSOC) as $route) {
        $routesByRecord[(int) $route['record_id']][] = $route;
    }
    $imageStatement = $database->prepare(
        'SELECT record_id, id, original_name
         FROM incoming_images
         WHERE record_id IN (' . $placeholders . ')
         ORDER BY record_id, id'
    );
    $imageStatement->execute($recordIds);
    $imagesByRecord = [];
    foreach ($imageStatement->fetchAll(PDO::FETCH_ASSOC) as $image) {
        $imagesByRecord[(int) $image['record_id']][] = $image;
    }
    $commentStatement = $database->prepare(
        'SELECT c.record_id, c.comment_text, c.created_at, a.username AS commented_by, a.role AS commented_by_role
         FROM incoming_comments c
         INNER JOIN accounts a ON a.id = c.account_id
         WHERE c.record_id IN (' . $placeholders . ')
         ORDER BY c.record_id, c.id'
    );
    $commentStatement->execute($recordIds);
    $commentsByRecord = [];
    foreach ($commentStatement->fetchAll(PDO::FETCH_ASSOC) as $comment) {
        $commentsByRecord[(int) $comment['record_id']][] = $comment;
    }
    foreach ($records as &$record) {
        $recordId = (int) $record['id'];
        $record['route_history'] = $routesByRecord[$recordId] ?? [];
        $record['attachments'] = $imagesByRecord[$recordId] ?? [];
        $record['comments'] = $commentsByRecord[$recordId] ?? [];
    }
    unset($record);
    return $records;
}

function find_incoming_record(PDO $database, int $recordId, int $year): ?array
{
    $statement = $database->prepare(
        'SELECT * FROM incoming_records WHERE id = :id AND record_year = :record_year LIMIT 1'
    );
    $statement->execute([
        'id' => $recordId,
        'record_year' => $year,
    ]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($record)) {
        return null;
    }

    $imageStatement = $database->prepare(
        'SELECT id, original_name FROM incoming_images WHERE record_id = :record_id ORDER BY id'
    );
    $imageStatement->execute(['record_id' => $recordId]);
    $record['attachments'] = $imageStatement->fetchAll(PDO::FETCH_ASSOC);
    return $record;
}

function list_incoming_years(PDO $database, string $office, bool $showAll = false): array
{
    $statement = $database->prepare(
        'SELECT r.record_year, COUNT(*) AS record_count
         FROM incoming_records r
         WHERE (
             :show_all = 1
             OR r.current_office = :current_office
             OR EXISTS (
                 SELECT 1
                 FROM incoming_routes history
                 WHERE history.record_id = r.id
                   AND (
                       history.from_office = :route_from_office
                       OR history.to_office = :route_to_office
                   )
             )
         )
         GROUP BY r.record_year
         ORDER BY r.record_year DESC'
    );
    $statement->execute([
        'show_all' => $showAll || $office === 'Records Office' ? 1 : 0,
        'current_office' => $office,
        'route_from_office' => $office,
        'route_to_office' => $office,
    ]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function count_incoming_records(PDO $database, string $office, bool $showAll = false): int
{
    $statement = $database->prepare(
        'SELECT COUNT(*) FROM incoming_records WHERE (:show_all = 1 OR current_office = :current_office)'
    );
    $statement->execute([
        'show_all' => $showAll ? 1 : 0,
        'current_office' => $office,
    ]);
    return (int) $statement->fetchColumn();
}

function valid_iso_date(mixed $value): bool
{
    if (!is_string($value) || $value === '') {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

function list_outgoing_years(PDO $database, int $accountId): array
{
    $statement = $database->prepare(
        'SELECT record_year, COUNT(*) AS record_count
         FROM outgoing_records
         WHERE account_id = :account_id
         GROUP BY record_year
         ORDER BY record_year DESC'
    );
    $statement->execute(['account_id' => $accountId]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function list_outgoing_records(
    PDO $database,
    int $accountId,
    ?int $year = null,
    ?int $month = null,
    string $search = '',
    ?int $book = null,
    ?int $day = null,
    string $priority = ''
): array
{
    $yearFilter = $year === null ? '' : ' AND r.record_year = :record_year';
    $monthFilter = $month === null ? '' : ' AND MONTH(r.date_sent) = :record_month';
    $bookFilter = $book === null ? '' : ' AND r.book_number = :book_number';
    $dayFilter = $day === null ? '' : ' AND DAY(r.date_sent) = :record_day';
    $priorityFilter = $priority === '' ? '' : ' AND r.priority = :record_priority';
    $searchFilter = $search === ''
        ? ''
        : ' AND (
            LOCATE(LOWER(:record_search), LOWER(CONCAT_WS(" ",
                r.record_number, r.addressee, r.source_origin, r.subject_matter,
                r.tdoc, r.delivery_method, r.delivery_details,
                r.location_type, r.location_details
            ))) > 0
        )';
    $statement = $database->prepare(
        'SELECT r.*,
                (SELECT COUNT(*) FROM outgoing_images i WHERE i.record_id = r.id) AS image_count
         FROM outgoing_records r
         WHERE r.account_id = :account_id
         ' . $yearFilter . '
         ' . $monthFilter . '
         ' . $bookFilter . '
         ' . $dayFilter . '
         ' . $priorityFilter . '
         ' . $searchFilter . '
         ORDER BY r.created_at DESC, r.id DESC
         LIMIT 50'
    );
    $parameters = ['account_id' => $accountId];
    if ($year !== null) {
        $parameters['record_year'] = $year;
    }
    if ($month !== null) {
        $parameters['record_month'] = $month;
    }
    if ($book !== null) {
        $parameters['book_number'] = $book;
    }
    if ($day !== null) {
        $parameters['record_day'] = $day;
    }
    if ($priority !== '') {
        $parameters['record_priority'] = $priority;
    }
    if ($search !== '') {
        $parameters['record_search'] = $search;
    }
    $statement->execute($parameters);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

function find_outgoing_record(PDO $database, int $accountId, int $recordId, int $year): ?array
{
    $statement = $database->prepare(
        'SELECT *
         FROM outgoing_records
         WHERE id = :id AND account_id = :account_id AND record_year = :record_year
         LIMIT 1'
    );
    $statement->execute([
        'id' => $recordId,
        'account_id' => $accountId,
        'record_year' => $year,
    ]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($record) ? $record : null;
}

function count_outgoing_records(PDO $database, int $accountId): int
{
    $statement = $database->prepare(
        'SELECT COUNT(*) FROM outgoing_records WHERE account_id = :account_id'
    );
    $statement->execute(['account_id' => $accountId]);
    return (int) $statement->fetchColumn();
}

function list_outgoing_images(
    PDO $database,
    int $accountId,
    ?int $year = null,
    ?int $month = null,
    string $search = '',
    ?int $day = null
): array
{
    $yearFilter = $year === null ? '' : ' AND r.record_year = :record_year';
    $monthFilter = $month === null ? '' : ' AND MONTH(r.date_sent) = :record_month';
    $dayFilter = $day === null ? '' : ' AND DAY(r.date_sent) = :record_day';
    $searchFilter = $search === ''
        ? ''
        : ' AND (
            LOCATE(LOWER(:record_search), LOWER(CONCAT_WS(" ",
                r.record_number, r.addressee, r.source_origin, r.subject_matter,
                r.tdoc, r.delivery_method, r.delivery_details,
                r.location_type, r.location_details
            ))) > 0
        )';
    $statement = $database->prepare(
        'SELECT i.id, i.record_id, i.original_name
         FROM outgoing_images i
         INNER JOIN outgoing_records r ON r.id = i.record_id
         WHERE r.account_id = :account_id
         ' . $yearFilter . '
         ' . $monthFilter . '
         ' . $dayFilter . '
         ' . $searchFilter . '
         ORDER BY i.id'
    );
    $parameters = ['account_id' => $accountId];
    if ($year !== null) {
        $parameters['record_year'] = $year;
    }
    if ($month !== null) {
        $parameters['record_month'] = $month;
    }
    if ($day !== null) {
        $parameters['record_day'] = $day;
    }
    if ($search !== '') {
        $parameters['record_search'] = $search;
    }
    $statement->execute($parameters);
    $imagesByRecord = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $image) {
        $imagesByRecord[(int) $image['record_id']][] = $image;
    }
    return $imagesByRecord;
}

function validate_outgoing_attachments(mixed $uploads): array
{
    if ($uploads === null) {
        return ['ok' => true, 'files' => [], 'error' => null];
    }
    if (
        !is_array($uploads)
        || !isset($uploads['name'], $uploads['tmp_name'], $uploads['error'])
        || !is_array($uploads['name'])
        || !is_array($uploads['tmp_name'])
        || !is_array($uploads['error'])
    ) {
        return ['ok' => false, 'files' => [], 'error' => 'The uploaded attachment data is invalid. Please try again.'];
    }

    $files = [];
    $totalBytes = 0;
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($uploads['error'] as $index => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'files' => [], 'error' => 'An attachment upload failed. Check the file size and try again.'];
        }
        if (!isset($uploads['name'][$index], $uploads['tmp_name'][$index])) {
            return ['ok' => false, 'files' => [], 'error' => 'The uploaded attachment data is incomplete. Please try again.'];
        }
        if (count($files) >= MAX_OUTGOING_ATTACHMENTS) {
            return ['ok' => false, 'files' => [], 'error' => 'You can attach up to 10 files to one record.'];
        }

        $temporaryPath = $uploads['tmp_name'][$index];
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            return ['ok' => false, 'files' => [], 'error' => 'An uploaded attachment could not be verified. Please try again.'];
        }
        $size = filesize($temporaryPath);
        if ($size === false || $size <= 0 || $size > MAX_OUTGOING_ATTACHMENT_BYTES) {
            return ['ok' => false, 'files' => [], 'error' => 'Each attachment must be smaller than 8 MB.'];
        }
        $totalBytes += $size;
        if ($totalBytes > MAX_OUTGOING_TOTAL_ATTACHMENT_BYTES) {
            return ['ok' => false, 'files' => [], 'error' => 'The combined attachment size must be 20 MB or less.'];
        }

        $mimeType = $fileInfo->file($temporaryPath);
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'], true)) {
            return ['ok' => false, 'files' => [], 'error' => 'Use JPEG, PNG, WebP, GIF, or PDF files only.'];
        }
        $imageData = file_get_contents($temporaryPath);
        if ($imageData === false) {
            return ['ok' => false, 'files' => [], 'error' => 'An uploaded attachment could not be read. Please try again.'];
        }

        $files[] = [
            'original_name' => basename((string) $uploads['name'][$index]),
            'mime_type' => $mimeType,
            'image_data' => $imageData,
        ];
    }

    return ['ok' => true, 'files' => $files, 'error' => null];
}

function escape_html(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
