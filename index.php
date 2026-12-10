<?php
declare(strict_types=1);

ini_set('session.use_strict_mode', '1');
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/web.php';
require_once __DIR__ . '/actions/outgoing.php';
require_once __DIR__ . '/actions/incoming.php';
require_once __DIR__ . '/actions/chat.php';
require_once __DIR__ . '/actions/backup.php';

$database = application_database();
$account = current_account($database);
$incomingOffice = incoming_account_office($account);
$canChat = can_use_office_chat($account);
$flash = $_SESSION['flash_message'] ?? null;
unset($_SESSION['flash_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash_message('The form submission is larger than the server allows. Reduce the image sizes and try again.');
        redirect_to();
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if (!csrf_is_valid()) {
        flash_message('Your form session expired. Please try again.');
        redirect_to();
    }

    if ($action === 'login') {
        $username = normalized_username($_POST['username'] ?? null);
        $password = $_POST['password'] ?? null;
        if ($username === null || !valid_password($password)) {
            flash_message('Enter a valid username and password.');
            redirect_to();
        }

        $matched = find_account($database, $username);
        if (
            $matched === null
            || $matched['role'] !== 'admin'
                && $matched['role'] !== 'outgoing'
                && !is_incoming_account_role($matched['role'])
            || !password_verify($password, $matched['password_hash'])
        ) {
            flash_message('Username or password is incorrect.');
            redirect_to();
        }

        session_regenerate_id(true);
        $_SESSION['account_id'] = (int) $matched['id'];
        flash_message('Signed in successfully.', 'success');
        redirect_to();
    }

    if ($action === 'bootstrap-admin') {
        if ($account !== null) {
            flash_message('Sign out before setting up an administrator.');
            redirect_to();
        }

        $statement = $database->query("SELECT COUNT(*) FROM accounts WHERE role = 'admin'");
        if ($statement !== false && (int) $statement->fetchColumn() > 0) {
            flash_message('An administrator has already been created.');
            redirect_to();
        }

        $username = normalized_username($_POST['username'] ?? null);
        $password = $_POST['password'] ?? null;
        if ($username === null || !valid_password($password)) {
            flash_message('Username must be 3–32 characters, and password must be 8–128 characters.');
            redirect_to('setup=1');
        }

        $statement = $database->prepare(
            'INSERT INTO accounts (username, password_hash, role, created_at)
             VALUES (:username, :password_hash, :role, :created_at)'
        );
        try {
            $statement->execute([
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'admin',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (PDOException) {
            flash_message('That username is already in use.');
            redirect_to('setup=1');
        }

        flash_message('Administrator created. Sign in with the username and password you just set up.', 'success');
        redirect_to();
    }

    if ($action === 'create-outgoing-record') {
        if ($account === null || $account['role'] !== 'outgoing') {
            flash_message('Sign in as an outgoing user to create an outgoing record.');
            redirect_to();
        }
        save_outgoing_record($database, $account);
    }

    if ($action === 'update-outgoing-record') {
        if ($account === null || $account['role'] !== 'outgoing') {
            flash_message('Sign in as an outgoing user to update records.');
            redirect_to();
        }
        update_outgoing_record($database, $account);
    }

    if ($action === 'delete-outgoing-record') {
        if ($account === null || $account['role'] !== 'outgoing') {
            flash_message('Sign in as an outgoing user to remove records.');
            redirect_to();
        }
        delete_outgoing_record($database, $account);
    }

    if ($action === 'create-incoming-record') {
        if ($account === null || $incomingOffice !== 'Records Office') {
            flash_message('Only the Records Office account can create incoming records.');
            redirect_to();
        }
        save_incoming_record($database, $account);
    }

    if ($action === 'update-incoming-record') {
        if ($account === null || $incomingOffice !== 'Records Office') {
            flash_message('Only the Records Office account can update incoming records.');
            redirect_to();
        }
        update_incoming_record($database, $account);
    }

    if ($action === 'route-incoming-record') {
        if ($account === null || $incomingOffice === null) {
            flash_message('Sign in with an incoming office account to route incoming records.');
            redirect_to();
        }
        route_incoming_record($database, $account);
    }

    if ($action === 'comment-on-incoming-record') {
        if ($account === null || $incomingOffice === null) {
            flash_message('Sign in with an incoming office account to comment on incoming records.');
            redirect_to();
        }
        comment_on_incoming_record($database, $account);
    }

    if ($action === 'send-office-chat-message') {
        if (!$canChat || $account === null) {
            flash_message('Sign in with an office account to send a message.');
            redirect_to();
        }
        send_office_chat_message($database, $account);
    }

    if ($action === 'create-user') {
        if ($account === null || $account['role'] !== 'admin') {
            flash_message('Sign in as an administrator to create user accounts.');
            redirect_to();
        }

        $username = normalized_username($_POST['username'] ?? null);
        $password = $_POST['password'] ?? null;
        $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
        $validRole = $role === 'outgoing' || is_incoming_account_role($role);
        if (
            $username === null
            || !valid_password($password)
            || !$validRole
        ) {
            flash_message('Enter a valid username, an 8–128 character password, and choose an account type.');
            redirect_to();
        }

        $statement = $database->prepare(
            'INSERT INTO accounts (username, password_hash, role, created_at)
             VALUES (:username, :password_hash, :role, :created_at)'
        );
        try {
            $statement->execute([
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (PDOException) {
            flash_message('That username is already in use.');
            redirect_to();
        }

        flash_message(account_role_label($role) . ' account "' . $username . '" created.', 'success');
        redirect_to();
    }

    if ($action === 'reset-user-password') {
        if ($account === null || $account['role'] !== 'admin') {
            flash_message('Sign in as an administrator to reset account passwords.');
            redirect_to();
        }

        $targetAccountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
        $newPassword = $_POST['new_password'] ?? null;
        if ($targetAccountId === false || $targetAccountId <= 0 || !valid_password($newPassword)) {
            flash_message('Choose an account and enter a password between 8 and 128 characters.');
            redirect_to('admin_view=accounts');
        }

        $statement = $database->prepare(
            'UPDATE accounts SET password_hash = :password_hash WHERE id = :id'
        );
        $statement->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $targetAccountId,
        ]);
        if ($statement->rowCount() < 1) {
            flash_message('Account not found, or the password is already set to that value.');
        } else {
            flash_message('Password updated successfully.', 'success');
        }
        redirect_to('admin_view=accounts');
    }

    if ($action === 'import-outgoing-backup') {
        if ($account === null || $account['role'] !== 'admin') {
            flash_message('Only an administrator can import a backup file.');
            redirect_to();
        }
        import_outgoing_backup($database);
    }

    if ($action === 'sign-out') {
        unset($_SESSION['account_id']);
        session_regenerate_id(true);
        flash_message('You have signed out.', 'success');
        redirect_to();
    }

    flash_message('Unknown form action.');
    redirect_to();
}

if ($account !== null && $account['role'] === 'admin' && ($_GET['admin_export'] ?? '') === 'download') {
    download_outgoing_backup($database);
}

$adminCount = $database->query("SELECT COUNT(*) FROM accounts WHERE role = 'admin'");
$hasAdmin = $adminCount !== false && (int) $adminCount->fetchColumn() > 0;
$showSetup = $account === null && !$hasAdmin && isset($_GET['setup']);
$requestedAdminView = $_GET['admin_view'] ?? 'accounts';
$adminView = $account !== null
    && $account['role'] === 'admin'
    && is_string($requestedAdminView)
    && in_array($requestedAdminView, ['accounts', 'import', 'export'], true)
        ? $requestedAdminView
        : 'accounts';
$requestedOutgoingView = $_GET['view'] ?? 'dashboard';
$outgoingView = is_string($requestedOutgoingView)
    && in_array($requestedOutgoingView, ['dashboard', 'entry', 'list', 'logbook'], true)
        ? $requestedOutgoingView
        : 'dashboard';
$requestedIncomingView = $_GET['incoming_view'] ?? 'list';
$incomingView = is_string($requestedIncomingView)
    && in_array($requestedIncomingView, ['dashboard', 'entry', 'list', 'logbook', 'tracking'], true)
        ? $requestedIncomingView
        : 'list';
if ($incomingView === 'tracking') {
    $incomingView = 'logbook';
}
if ($incomingOffice !== 'Records Office' && $incomingView === 'entry') {
    $incomingView = 'list';
}
$chatView = $canChat && ($_GET['chat'] ?? '') === '1';
$chatContacts = $chatView && $account !== null
    ? list_chat_contacts($database, (int) $account['id'])
    : [];
$requestedChatContactId = filter_var($_GET['with'] ?? null, FILTER_VALIDATE_INT);
$chatRecipient = $chatView
    && $account !== null
    && $requestedChatContactId !== false
    && $requestedChatContactId !== null
    && $requestedChatContactId > 0
        ? find_chat_contact($database, (int) $account['id'], $requestedChatContactId)
        : null;
$chatMessages = $chatRecipient !== null && $account !== null
    ? list_chat_messages($database, (int) $account['id'], (int) $chatRecipient['id'])
    : [];
if (($_GET['chat_notifications'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!$canChat || $account === null) {
        http_response_code(403);
        echo json_encode(['error' => 'Office chat is unavailable.']);
        exit;
    }

    $pollContactId = filter_var($_GET['with'] ?? null, FILTER_VALIDATE_INT);
    $pollAfterId = filter_var($_GET['after'] ?? 0, FILTER_VALIDATE_INT);
    $pollContact = $pollContactId !== false && $pollContactId !== null && $pollContactId > 0
        ? find_chat_contact($database, (int) $account['id'], $pollContactId)
        : null;
    $newChatMessages = [];
    if ($pollContact !== null) {
        $afterId = $pollAfterId !== false && $pollAfterId !== null && $pollAfterId > 0
            ? $pollAfterId
            : 0;
        $newChatMessages = list_chat_messages_after(
            $database,
            (int) $account['id'],
            (int) $pollContact['id'],
            $afterId
        );
        if ($newChatMessages !== []) {
            $lastNewMessage = $newChatMessages[count($newChatMessages) - 1];
            mark_chat_messages_read(
                $database,
                (int) $account['id'],
                (int) $pollContact['id'],
                $afterId,
                (int) $lastNewMessage['id']
            );
        }
        foreach ($newChatMessages as &$newChatMessage) {
            $senderIsCurrentAccount = (int) $newChatMessage['sender_id'] === (int) $account['id'];
            $sender = $senderIsCurrentAccount ? $account : $pollContact;
            $newChatMessage['sender_username'] = (string) $sender['username'];
            $newChatMessage['sender_role'] = (string) $sender['role'];
            $newChatMessage['sender_office'] = account_role_label((string) $sender['role']);
        }
        unset($newChatMessage);
    }
    $unreadChatThreads = list_unread_chat_threads($database, (int) $account['id']);
    echo json_encode([
        'new_messages' => $newChatMessages,
        'unread_threads' => $unreadChatThreads,
    ], JSON_THROW_ON_ERROR);
    exit;
}
if ($chatRecipient !== null && $account !== null && $chatMessages !== []) {
    $lastChatMessage = $chatMessages[count($chatMessages) - 1];
    mark_chat_messages_read(
        $database,
        (int) $account['id'],
        (int) $chatRecipient['id']
    );
}
$chatUnreadThreads = $canChat && $account !== null
    ? list_unread_chat_threads($database, (int) $account['id'])
    : [];
$chatUnreadCounts = [];
$chatUnreadTotal = 0;
foreach ($chatUnreadThreads as $unreadThread) {
    $unreadCount = (int) $unreadThread['unread_count'];
    $chatUnreadCounts[(int) $unreadThread['contact_id']] = $unreadCount;
    $chatUnreadTotal += $unreadCount;
}
$chatLastMessageId = $chatMessages === []
    ? 0
    : (int) $chatMessages[count($chatMessages) - 1]['id'];
$requestedRecordYear = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
$outgoingRecordYear = in_array($outgoingView, ['list', 'logbook'], true)
    && $requestedRecordYear !== false
    && $requestedRecordYear !== null
    && $requestedRecordYear >= 1970
    && $requestedRecordYear <= (int) date('Y') + OUTGOING_YEAR_RANGE
        ? $requestedRecordYear
        : null;
$requestedRecordMonth = filter_var($_GET['month'] ?? null, FILTER_VALIDATE_INT);
$outgoingRecordMonth = $outgoingRecordYear !== null
    && $requestedRecordMonth !== false
    && $requestedRecordMonth !== null
    && $requestedRecordMonth >= 1
    && $requestedRecordMonth <= 12
        ? $requestedRecordMonth
        : null;
$requestedRecordDay = filter_var($_GET['day'] ?? null, FILTER_VALIDATE_INT);
$outgoingRecordDay = $outgoingRecordYear !== null
    && $requestedRecordDay !== false
    && $requestedRecordDay !== null
    && $requestedRecordDay >= 1
    && $requestedRecordDay <= 31
        ? $requestedRecordDay
        : null;
$requestedRecordBook = filter_var($_GET['book'] ?? null, FILTER_VALIDATE_INT);
$outgoingRecordBook = $requestedRecordYear !== null
    && $requestedRecordBook !== false
    && $requestedRecordBook !== null
    && $requestedRecordBook >= 1
    && $requestedRecordBook <= 15
        ? $requestedRecordBook
        : null;
$requestedRecordSearch = $_GET['search'] ?? '';
$outgoingRecordSearch = is_string($requestedRecordSearch)
    ? trim($requestedRecordSearch)
    : '';
$requestedOutgoingPriority = $_GET['priority'] ?? '';
$outgoingPriority = is_string($requestedOutgoingPriority)
    && array_key_exists($requestedOutgoingPriority, RECORD_PRIORITIES)
        ? $requestedOutgoingPriority
        : '';
$requestedEditId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$outgoingEditId = $outgoingRecordYear !== null
    && $requestedEditId !== false
    && $requestedEditId !== null
    && $requestedEditId > 0
        ? $requestedEditId
        : null;
$accountList = $account !== null && $account['role'] === 'admin'
    ? list_accounts($database)
    : [];
$requestedIncomingDate = $_GET['incoming_date'] ?? '';
$incomingDate = is_string($requestedIncomingDate) && valid_iso_date($requestedIncomingDate)
    ? $requestedIncomingDate
    : '';
$requestedIncomingBook = filter_var($_GET['incoming_book'] ?? null, FILTER_VALIDATE_INT);
$incomingBook = $requestedIncomingBook !== false
    && $requestedIncomingBook !== null
    && $requestedIncomingBook >= 1
    && $requestedIncomingBook <= 15
        ? $requestedIncomingBook
        : null;
$requestedIncomingSearch = $_GET['incoming_search'] ?? '';
$incomingSearch = is_string($requestedIncomingSearch) ? trim($requestedIncomingSearch) : '';
$requestedIncomingPriority = $_GET['incoming_priority'] ?? '';
$incomingPriority = is_string($requestedIncomingPriority)
    && array_key_exists($requestedIncomingPriority, RECORD_PRIORITIES)
        ? $requestedIncomingPriority
        : '';
$requestedIncomingYear = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
$incomingRecordYear = in_array($incomingView, ['list', 'logbook'], true)
    && $requestedIncomingYear !== false
    && $requestedIncomingYear !== null
    && $requestedIncomingYear >= 1970
    && $requestedIncomingYear <= (int) date('Y') + OUTGOING_YEAR_RANGE
        ? $requestedIncomingYear
        : null;
$requestedIncomingEditId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$incomingEditId = $incomingOffice === 'Records Office'
    && $incomingView === 'list'
    && $incomingRecordYear !== null
    && $requestedIncomingEditId !== false
    && $requestedIncomingEditId !== null
    && $requestedIncomingEditId > 0
        ? $requestedIncomingEditId
        : null;
$requestedIncomingMonth = filter_var($_GET['incoming_month'] ?? null, FILTER_VALIDATE_INT);
$incomingMonth = $incomingRecordYear !== null
    && $requestedIncomingMonth !== false
    && $requestedIncomingMonth !== null
    && $requestedIncomingMonth >= 1
    && $requestedIncomingMonth <= 12
        ? $requestedIncomingMonth
        : null;
$requestedIncomingDay = filter_var($_GET['incoming_day'] ?? null, FILTER_VALIDATE_INT);
$incomingDay = $incomingRecordYear !== null
    && $requestedIncomingDay !== false
    && $requestedIncomingDay !== null
    && $requestedIncomingDay >= 1
    && $requestedIncomingDay <= 31
        ? $requestedIncomingDay
        : null;
$incomingYears = $incomingOffice !== null
    && in_array($incomingView, ['list', 'logbook'], true)
    && $incomingRecordYear === null
        ? list_incoming_years($database, $incomingOffice, $incomingView === 'logbook')
        : [];
$incomingRecords = $incomingOffice !== null
    && ($incomingView === 'dashboard'
        || in_array($incomingView, ['list', 'logbook'], true) && $incomingRecordYear !== null)
    ? list_incoming_records(
        $database,
        $incomingOffice,
        $incomingView === 'dashboard' || $incomingView === 'logbook',
        $incomingRecordYear
    )
    : [];
$incomingEditingEntry = $incomingEditId !== null && $incomingRecordYear !== null
    ? find_incoming_record($database, $incomingEditId, $incomingRecordYear)
    : null;
if (in_array($incomingView, ['list', 'logbook'], true) && $incomingRecordYear !== null) {
    $incomingRecords = array_values(array_filter($incomingRecords, static function (array $record) use ($incomingDate, $incomingMonth, $incomingDay, $incomingBook, $incomingSearch, $incomingPriority): bool {
        if ($incomingDate !== '' && ($record['date_sent'] ?? '') !== $incomingDate) {
            return false;
        }
        $receivedDate = (string) ($record['date_sent'] ?? '');
        if ($incomingMonth !== null && (int) substr($receivedDate, 5, 2) !== $incomingMonth) {
            return false;
        }
        if ($incomingDay !== null && (int) substr($receivedDate, 8, 2) !== $incomingDay) {
            return false;
        }
        if ($incomingBook !== null && (int) ($record['book_number'] ?? 0) !== $incomingBook) {
            return false;
        }
        if ($incomingPriority !== '' && ($record['priority'] ?? 'not_urgent') !== $incomingPriority) {
            return false;
        }
        if ($incomingSearch === '') {
            return true;
        }
        $parts = [
            $record['book_number'] ?? '', $record['record_number'] ?? '', $record['tdoc'] ?? '',
            $record['source_origin'] ?? '', $record['subject_matter'] ?? '',
        ];
        foreach ($record['route_history'] ?? [] as $route) {
            $parts[] = $route['action_taken'] ?? '';
        }
        foreach ($record['comments'] ?? [] as $comment) {
            $parts[] = $comment['comment_text'] ?? '';
        }
        return stripos(implode(' ', $parts), $incomingSearch) !== false;
    }));
}
$outgoingRecordCount = $account !== null && $account['role'] === 'outgoing'
    ? count_outgoing_records($database, (int) $account['id'])
    : 0;
$outgoingRecentEntries = $account !== null
    && $account['role'] === 'outgoing'
    && $outgoingView === 'dashboard'
        ? array_slice(list_outgoing_records($database, (int) $account['id']), 0, 3)
        : [];
$incomingRecordCount = $incomingOffice !== null
    ? count_incoming_records($database, $incomingOffice, true)
    : 0;
$incomingRecentEntries = $incomingOffice !== null && $incomingView === 'dashboard'
    ? array_slice($incomingRecords, 0, 3)
    : [];
$outgoingYears = $account !== null
    && $account['role'] === 'outgoing'
    && in_array($outgoingView, ['list', 'logbook'], true)
        ? list_outgoing_years($database, (int) $account['id'])
        : [];
$outgoingEntries = $account !== null
    && $account['role'] === 'outgoing'
    && in_array($outgoingView, ['list', 'logbook'], true)
    && $outgoingRecordYear !== null
    && $outgoingEditId === null
    ? list_outgoing_records(
        $database,
        (int) $account['id'],
        $outgoingRecordYear,
        $outgoingRecordMonth,
        $outgoingRecordSearch,
        $outgoingRecordBook,
        $outgoingRecordDay,
        $outgoingPriority
    )
    : [];
$outgoingImages = $account !== null
    && $account['role'] === 'outgoing'
    && in_array($outgoingView, ['list', 'logbook'], true)
    && $outgoingRecordYear !== null
    ? list_outgoing_images(
        $database,
        (int) $account['id'],
        $outgoingRecordYear,
        $outgoingRecordMonth,
        $outgoingRecordSearch,
        $outgoingRecordDay
    )
    : [];
$outgoingEditingEntry = $account !== null
    && $account['role'] === 'outgoing'
    && $outgoingView === 'list'
    && $outgoingRecordYear !== null
    && $outgoingEditId !== null
        ? find_outgoing_record(
            $database,
            (int) $account['id'],
            $outgoingEditId,
            $outgoingRecordYear
        )
        : null;
$outgoingPageTitles = [
    'dashboard' => 'Dashboard',
    'entry' => 'Outgoing Entry',
    'list' => 'Outgoing List',
    'logbook' => 'Logbook',
];
$pageTitle = $chatView
    ? 'Private Chat | DAR-RMS'
    : ($account !== null && $account['role'] === 'outgoing'
    ? $outgoingPageTitles[$outgoingView] . ' | DAR-RMS'
    : ($incomingOffice !== null
        ? ['dashboard' => 'Dashboard', 'entry' => 'Incoming Entry', 'list' => 'Incoming List', 'logbook' => 'Incoming Routing Slip'][$incomingView] . ' | DAR-RMS'
        : ($account !== null && $account['role'] === 'admin'
            ? ['accounts' => 'Manage Accounts', 'import' => 'Import Backup', 'export' => 'Export Backup'][$adminView] . ' | DAR-RMS'
            : 'Sign in | DAR-RMS')));
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Sign in to the DAR-RMS incoming and outgoing records workspace." />
    <title><?= escape_html($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="assets/dar-rms-logo.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/styles.css?v=<?= (int) filemtime(__DIR__ . '/assets/css/styles.css') ?>" />
    <script src="assets/js/script.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/script.js') ?>" defer></script>
  </head>
  <body class="<?= $account === null ? 'login-background' : 'dashboard-background' ?>">
    <main class="page-shell<?= $account !== null ? ' page-shell-dashboard' : '' ?>">
      <section class="welcome-panel<?= $account !== null ? ' workspace-sidebar' : '' ?>" aria-label="<?= $account !== null && $account['role'] === 'admin' ? 'Administrator navigation' : ($incomingOffice !== null ? 'Incoming workspace navigation' : ($account !== null ? 'Outgoing workspace navigation' : 'About DAR-RMS')) ?>">
        <a class="brand brand-light" href="index.php" aria-label="DAR-RMS home">
          <img class="brand-logo" src="assets/dar-rms-logo.png" alt="" />
          <span class="brand-copy">
            <span class="brand-name">DAR-RMS</span>
            <span class="brand-description">DAR (RECORD MANAGEMENT SYSTEM)</span>
          </span>
        </a>

        <?php if ($account !== null && $account['role'] === 'outgoing'): ?>
          <nav class="workspace-nav" aria-label="Outgoing sections">
            <a href="index.php?view=dashboard"<?= !$chatView && $outgoingView === 'dashboard' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" /></svg>
              <span>Dashboard</span>
            </a>
            <a href="index.php?view=entry"<?= !$chatView && $outgoingView === 'entry' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z" /></svg>
              <span>Outgoing Entry</span>
            </a>
            <a href="index.php?view=list"<?= !$chatView && $outgoingView === 'list' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12" /><circle cx="4" cy="6" r=".7" /><circle cx="4" cy="12" r=".7" /><circle cx="4" cy="18" r=".7" /></svg>
              <span>List</span>
            </a>
            <a href="index.php?view=logbook"<?= !$chatView && $outgoingView === 'logbook' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 4.5h12a2 2 0 0 1 2 2v13H8a2 2 0 0 1-2-2v-13Z" /><path d="M6 4.5v13a2 2 0 0 1-2 2M10 8h6m-6 4h6m-6 4h4" /></svg>
              <span>Logbook</span>
            </a>
            <a class="workspace-chat-link" href="index.php?chat=1"<?= $chatView ? ' aria-current="page"' : '' ?>
              data-chat-notifications
              data-chat-endpoint="index.php?chat_notifications=1"
              data-chat-user-id="<?= (int) $account['id'] ?>"
              data-chat-contact-id="<?= $chatRecipient === null ? '' : (int) $chatRecipient['id'] ?>"
              data-chat-last-message-id="<?= $chatLastMessageId ?>"
              data-chat-initial-unreads="<?= escape_html(json_encode($chatUnreadThreads, JSON_THROW_ON_ERROR)) ?>">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H7l-3.5 2v-5A7.5 7.5 0 1 1 20 11.5Z" /><path d="M8 10h8M8 14h5" /></svg>
              <span>Chat</span>
              <span class="chat-unread-badge" data-chat-unread-badge<?= $chatUnreadTotal === 0 ? ' hidden' : '' ?>><?= $chatUnreadTotal ?></span>
            </a>
          </nav>
        <?php elseif ($incomingOffice !== null): ?>
          <nav class="workspace-nav" aria-label="Incoming sections">
            <a href="index.php?incoming_view=dashboard"<?= !$chatView && $incomingView === 'dashboard' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="3.5" width="7" height="7" rx="1.5" /><rect x="3.5" y="13.5" width="7" height="7" rx="1.5" /><rect x="13.5" y="13.5" width="7" height="7" rx="1.5" /></svg>
              <span>Dashboard</span>
            </a>
            <?php if ($incomingOffice === 'Records Office'): ?>
              <a href="index.php?incoming_view=entry"<?= !$chatView && $incomingView === 'entry' ? ' aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 20h9" /><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z" /></svg>
                <span>Incoming Entry</span>
              </a>
            <?php endif; ?>
            <a href="index.php?incoming_view=list"<?= !$chatView && $incomingView === 'list' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M8 6h12M8 12h12M8 18h12" /><circle cx="4" cy="6" r=".7" /><circle cx="4" cy="12" r=".7" /><circle cx="4" cy="18" r=".7" /></svg>
              <span>List</span>
            </a>
            <a href="index.php?incoming_view=logbook"<?= !$chatView && $incomingView === 'logbook' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" /><circle cx="19" cy="7" r="1" /></svg>
              <span>Routing Slip</span>
            </a>
            <a class="workspace-chat-link" href="index.php?chat=1"<?= $chatView ? ' aria-current="page"' : '' ?>
              data-chat-notifications
              data-chat-endpoint="index.php?chat_notifications=1"
              data-chat-user-id="<?= (int) $account['id'] ?>"
              data-chat-contact-id="<?= $chatRecipient === null ? '' : (int) $chatRecipient['id'] ?>"
              data-chat-last-message-id="<?= $chatLastMessageId ?>"
              data-chat-initial-unreads="<?= escape_html(json_encode($chatUnreadThreads, JSON_THROW_ON_ERROR)) ?>">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H7l-3.5 2v-5A7.5 7.5 0 1 1 20 11.5Z" /><path d="M8 10h8M8 14h5" /></svg>
              <span>Chat</span>
              <span class="chat-unread-badge" data-chat-unread-badge<?= $chatUnreadTotal === 0 ? ' hidden' : '' ?>><?= $chatUnreadTotal ?></span>
            </a>
          </nav>
        <?php elseif ($account !== null && $account['role'] === 'admin'): ?>
          <nav class="workspace-nav" aria-label="Administrator sections">
            <a href="index.php?admin_view=accounts"<?= $adminView === 'accounts' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.5" /><path d="M3.5 20v-1.2a5.5 5.5 0 0 1 11 0V20ZM16 5.5a3 3 0 0 1 0 5.8m1.2 3.3a4.5 4.5 0 0 1 3.3 4.3V20h-3" /></svg>
              <span>Manage Account</span>
            </a>
            <a href="index.php?admin_view=import"<?= $adminView === 'import' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 15V3m0 0L7.5 7.5M12 3l4.5 4.5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5" /></svg>
              <span>Import</span>
            </a>
            <a href="index.php?admin_view=export"<?= $adminView === 'export' ? ' aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 9v12m0 0 4.5-4.5M12 21l-4.5-4.5M4 10V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v5" /></svg>
              <span>Export</span>
            </a>
          </nav>
        <?php else: ?>
          <div class="welcome-copy">
            <span class="eyebrow"><span class="status-dot"></span> YOUR WORKSPACE, IN SYNC</span>
            <h1>Every record, in order.<br />Every detail, at hand.</h1>
            <p>Keep records organized, routed, accurate, and easy to find.</p>
          </div>
        <?php endif; ?>

        <div class="panel-footer">
          
        </div>
        <span class="decorative-orb orb-one" aria-hidden="true"></span>
        <span class="decorative-orb orb-two" aria-hidden="true"></span>
      </section>

      <?php if ($canChat): ?>
        <a class="chat-message-toast" href="index.php?chat=1" data-chat-toast role="status" hidden></a>
      <?php endif; ?>

      <section class="login-panel" aria-label="Account access">
        <?php if ($account === null): ?>
          <button class="theme-toggle" type="button" aria-label="Toggle dark mode" aria-pressed="false" title="Toggle dark mode" data-theme-toggle>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 3h6l1.2 4H7.8L9 3Z" fill="currentColor" /><path d="M8 7h8v11l-4 3-4-3V7Z" /><path d="M10 11h4M12 2V1M7 2 5.8 1M17 2l1.2-1" /></svg>
          </button>
        <?php endif; ?>
        <?php if ($account === null): ?>
          <span class="decorative-orb orb-one login-orb-one" aria-hidden="true"></span>
          <span class="decorative-orb orb-two login-orb-two" aria-hidden="true"></span>
        <?php endif; ?>
        <div class="mobile-brand-wrap">
          <a class="brand brand-dark" href="index.php" aria-label="DAR-RMS home">
            <img class="brand-logo" src="assets/dar-rms-logo.png" alt="" />
            <span class="brand-copy">
              <span class="brand-name">DAR-RMS</span>
              <span class="brand-description">DAR (RECORD MANAGEMENT SYSTEM)</span>
            </span>
          </a>
        </div>

        <?php if ($chatView): ?>
          <?php require __DIR__ . '/pages/chat.php'; ?>
        <?php elseif ($account !== null && $account['role'] === 'admin'): ?>
          <?php require __DIR__ . '/pages/admin.php'; ?>
        <?php elseif ($account !== null && $account['role'] === 'outgoing'): ?>
          <?php require __DIR__ . '/pages/outgoing.php'; ?>
        <?php elseif ($incomingOffice !== null): ?>
          <?php require __DIR__ . '/pages/incoming.php'; ?>
        <?php elseif ($showSetup): ?>
          <div class="login-content">
            <div class="login-heading">
              <span class="welcome-back">ONE-TIME SETUP</span>
              <h1>Create administrator</h1>
              <p>Create the first local administrator account.</p>
            </div>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
              <input type="hidden" name="action" value="bootstrap-admin" />
              <div class="form-field">
                <label for="setup-username">Admin username</label>
                <input id="setup-username" name="username" type="text" autocomplete="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9]+(([._]|-)[A-Za-z0-9]+)*" required />
              </div>
              <div class="form-field">
                <label for="setup-password">Admin password</label>
                <div class="input-wrap">
                  <input id="setup-password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="128" required />
                  <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" data-password-toggle="setup-password">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M2.5 10s2.7-5 7.5-5 7.5 5 7.5 5-2.7 5-7.5 5-7.5-5-7.5-5Z" /><circle cx="10" cy="10" r="2" /></svg>
                  </button>
                </div>
              </div>
              <button class="submit-button" type="submit"><span>Create administrator</span></button>
              <?php if (is_array($flash)): ?>
                <p class="form-message" data-kind="<?= escape_html($flash['kind'] ?? 'error') ?>" role="status"><?= escape_html($flash['message'] ?? '') ?></p>
              <?php endif; ?>
            </form>
            <a class="text-link back-link" href="index.php">Back to sign in</a>
          </div>
        <?php else: ?>
          <div class="login-content">
            <div class="login-heading">
              <span class="welcome-back">WELCOME BACK</span>
              <h1 id="login-title">Sign in to your account</h1>
              <p>Enter your username and password to continue.</p>
            </div>
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
              <input type="hidden" name="action" value="login" />
              <div class="form-field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" placeholder="Enter your username" autocomplete="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9]+(([._]|-)[A-Za-z0-9]+)*" required />
              </div>
              <div class="form-field">
                <label for="password">Password</label>
                <div class="input-wrap">
                  <input id="password" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" minlength="8" maxlength="128" required />
                  <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false" data-password-toggle="password">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M2.5 10s2.7-5 7.5-5 7.5 5 7.5 5-2.7 5-7.5 5-7.5-5-7.5-5Z" /><circle cx="10" cy="10" r="2" /></svg>
                  </button>
                </div>
              </div>
              <button class="submit-button" type="submit">
                <span>Sign in</span>
                <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10h12m-5-5 5 5-5 5" /></svg>
              </button>
              <?php if (is_array($flash)): ?>
                <p class="form-message" data-kind="<?= escape_html($flash['kind'] ?? 'error') ?>" role="status"><?= escape_html($flash['message'] ?? '') ?></p>
              <?php endif; ?>
            </form>
            <div class="login-bottom">
              <p>Need an account? Ask your administrator to get access.</p>
              <div class="secure-note">
              
              </div>
            </div>
          </div>
        <?php endif; ?>
        <span class="login-copyright">© 2026 DAR-RMS. All rights reserved.</span>
      </section>
    </main>
  </body>
</html>
