<?php
declare(strict_types=1);

function incoming_list_return_query(
    mixed $viewValue,
    mixed $yearValue,
    mixed $monthValue = null,
    mixed $dayValue = null,
    mixed $bookValue = null,
    mixed $searchValue = null,
    ?int $editId = null,
    mixed $priorityValue = null
): string {
    $view = is_string($viewValue) && in_array($viewValue, ['list', 'logbook'], true)
        ? $viewValue
        : 'list';
    $query = ['incoming_view' => $view];
    $year = filter_var($yearValue, FILTER_VALIDATE_INT);
    if (
        $year !== false
        && $year !== null
        && $year >= 1970
        && $year <= (int) date('Y') + OUTGOING_YEAR_RANGE
    ) {
        $query['year'] = $year;
        $month = filter_var($monthValue, FILTER_VALIDATE_INT);
        if ($month !== false && $month !== null && $month >= 1 && $month <= 12) {
            $query['incoming_month'] = $month;
        }
        $day = filter_var($dayValue, FILTER_VALIDATE_INT);
        if ($day !== false && $day !== null && $day >= 1 && $day <= 31) {
            $query['incoming_day'] = $day;
        }
        $book = filter_var($bookValue, FILTER_VALIDATE_INT);
        if ($book !== false && $book !== null && $book >= 1 && $book <= 15) {
            $query['incoming_book'] = $book;
        }
    }
    if (is_string($searchValue) && trim($searchValue) !== '') {
        $query['incoming_search'] = trim($searchValue);
    }
    if (is_string($priorityValue) && array_key_exists($priorityValue, RECORD_PRIORITIES)) {
        $query['incoming_priority'] = $priorityValue;
    }
    if ($editId !== null && $editId > 0) {
        $query['edit'] = $editId;
    }
    return http_build_query($query);
}

function save_incoming_record(PDO $database, array $account): never
{
    if (incoming_account_office($account) !== 'Records Office') {
        flash_message('Only the Records Office account can create incoming records.');
        redirect_to();
    }

    $record = validate_outgoing_record_input('incoming_view=entry');
    $uploads = validate_outgoing_attachments($_FILES['attachments'] ?? null);
    if (!$uploads['ok']) {
        flash_message((string) $uploads['error']);
        redirect_to('incoming_view=entry');
    }

    try {
        $database->beginTransaction();
        $statement = $database->prepare(
            'INSERT INTO incoming_records (
                account_id, book_number, record_number, record_year, source_origin,
                priority,
                location_type, location_details, delivery_method, delivery_details,
                tdoc, addressee, date_sent, subject_matter, action_unit, remarks,
                released_by, letter_date, current_office, created_at
            ) VALUES (
                :account_id, :book_number, :record_number, :record_year, :source_origin,
                :priority,
                :location_type, :location_details, :delivery_method, :delivery_details,
                :tdoc, :addressee, :date_sent, :subject_matter, :action_unit, :remarks,
                :released_by, :letter_date, :current_office, :created_at
            )'
        );
        $createdAt = gmdate('Y-m-d H:i:s');
        $statement->execute([
            'account_id' => (int) $account['id'],
            'book_number' => $record['book_number'],
            'record_number' => $record['record_number'],
            'record_year' => $record['record_year'],
            'source_origin' => $record['source_origin'],
            'priority' => $record['priority'],
            'location_type' => $record['location_type'],
            'location_details' => '',
            'delivery_method' => $record['delivery_method'],
            'delivery_details' => $record['delivery_details'],
            'tdoc' => $record['tdoc'],
            'addressee' => $record['addressee'],
            'date_sent' => $record['date_sent'],
            'subject_matter' => $record['subject_matter'],
            'action_unit' => $record['action_unit'],
            'remarks' => $record['remarks'],
            'released_by' => $record['released_by'],
            'letter_date' => $record['letter_date'],
            'current_office' => 'Records Office',
            'created_at' => $createdAt,
        ]);
        $recordId = (int) $database->lastInsertId();
        $routeStatement = $database->prepare(
            'INSERT INTO incoming_routes (record_id, from_office, to_office, action_taken, account_id, routed_at)
             VALUES (:record_id, :from_office, :to_office, :action_taken, :account_id, :routed_at)'
        );
        $routeStatement->execute([
            'record_id' => $recordId,
            'from_office' => 'Records Office',
            'to_office' => 'Records Office',
            'action_taken' => 'Received and registered at Records Office.',
            'account_id' => (int) $account['id'],
            'routed_at' => $createdAt,
        ]);

        $imageStatement = $database->prepare(
            'INSERT INTO incoming_images (record_id, original_name, mime_type, image_data, created_at)
             VALUES (:record_id, :original_name, :mime_type, :image_data, :created_at)'
        );
        foreach ($uploads['files'] as $image) {
            $imageStatement->bindValue(':record_id', $recordId, PDO::PARAM_INT);
            $imageStatement->bindValue(':original_name', $image['original_name'], PDO::PARAM_STR);
            $imageStatement->bindValue(':mime_type', $image['mime_type'], PDO::PARAM_STR);
            $imageStatement->bindValue(':image_data', $image['image_data'], PDO::PARAM_LOB);
            $imageStatement->bindValue(':created_at', $createdAt, PDO::PARAM_STR);
            $imageStatement->execute();
        }
        $database->commit();
    } catch (PDOException $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        error_log('Incoming record save failed: ' . $error->getMessage());
        flash_message(
            (int) ($error->errorInfo[1] ?? 0) === 1062
                ? 'An incoming record with that book, record number, and year already exists.'
                : 'The incoming record could not be saved. Please try again.'
        );
        redirect_to('incoming_view=entry');
    }

    flash_message('Incoming record saved at Records Office.', 'success');
    redirect_to('incoming_view=list');
}

function update_incoming_record(PDO $database, array $account): never
{
    if (incoming_account_office($account) !== 'Records Office') {
        flash_message('Only the Records Office account can update incoming records.');
        redirect_to('incoming_view=list');
    }

    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    $returnYear = filter_var($_POST['return_year'] ?? null, FILTER_VALIDATE_INT);
    $returnQuery = incoming_list_return_query(
        'list',
        $_POST['return_year'] ?? null,
        $_POST['return_month'] ?? null,
        $_POST['return_day'] ?? null,
        $_POST['return_book'] ?? null,
        $_POST['return_search'] ?? null,
        null,
        $_POST['return_priority'] ?? null
    );
    $returnEditQuery = incoming_list_return_query(
        'list',
        $_POST['return_year'] ?? null,
        $_POST['return_month'] ?? null,
        $_POST['return_day'] ?? null,
        $_POST['return_book'] ?? null,
        $_POST['return_search'] ?? null,
        $recordId !== false && $recordId !== null && $recordId > 0 ? $recordId : null,
        $_POST['return_priority'] ?? null
    );
    if (
        $recordId === false
        || $recordId === null
        || $recordId <= 0
        || $returnYear === false
        || $returnYear === null
        || $returnYear < 1970
        || $returnYear > (int) date('Y') + OUTGOING_YEAR_RANGE
    ) {
        flash_message('The incoming record could not be found.');
        redirect_to($returnQuery);
    }

    $record = validate_outgoing_record_input($returnEditQuery);

    try {
        $database->beginTransaction();
        $findRecord = $database->prepare(
            'SELECT id FROM incoming_records WHERE id = :id AND record_year = :return_year FOR UPDATE'
        );
        $findRecord->execute([
            'id' => $recordId,
            'return_year' => $returnYear,
        ]);
        if ($findRecord->fetchColumn() === false) {
            $database->rollBack();
            flash_message('The incoming record could not be found.');
            redirect_to($returnQuery);
        }

        $statement = $database->prepare(
            'UPDATE incoming_records
             SET book_number = :book_number,
                 record_number = :record_number,
                 record_year = :record_year,
                 source_origin = :source_origin,
                 priority = :priority,
                 location_type = :location_type,
                 location_details = :location_details,
                 delivery_method = :delivery_method,
                 delivery_details = :delivery_details,
                 tdoc = :tdoc,
                 addressee = :addressee,
                 date_sent = :date_sent,
                 subject_matter = :subject_matter,
                 letter_date = :letter_date
             WHERE id = :id AND record_year = :return_year'
        );
        $statement->execute([
            'book_number' => $record['book_number'],
            'record_number' => $record['record_number'],
            'record_year' => $record['record_year'],
            'source_origin' => $record['source_origin'],
            'priority' => $record['priority'],
            'location_type' => $record['location_type'],
            'location_details' => '',
            'delivery_method' => $record['delivery_method'],
            'delivery_details' => $record['delivery_details'],
            'tdoc' => $record['tdoc'],
            'addressee' => $record['addressee'],
            'date_sent' => $record['date_sent'],
            'subject_matter' => $record['subject_matter'],
            'letter_date' => $record['letter_date'],
            'id' => $recordId,
            'return_year' => $returnYear,
        ]);
        $database->commit();
    } catch (PDOException $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        error_log('Incoming record update failed: ' . $error->getMessage());
        flash_message(
            (int) ($error->errorInfo[1] ?? 0) === 1062
                ? 'An incoming record with that book, record number, and year already exists.'
                : 'The incoming record could not be updated. Please try again.'
        );
        redirect_to($returnEditQuery);
    }

    flash_message('Incoming record updated.', 'success');
    $returnMonth = filter_var($_POST['return_month'] ?? null, FILTER_VALIDATE_INT);
    if ($returnMonth !== false && $returnMonth !== null && $returnMonth >= 1 && $returnMonth <= 12) {
        $returnMonth = (int) date('n', strtotime($record['date_sent']));
    } else {
        $returnMonth = null;
    }
    $returnDay = filter_var($_POST['return_day'] ?? null, FILTER_VALIDATE_INT);
    if ($returnDay !== false && $returnDay !== null && $returnDay >= 1 && $returnDay <= 31) {
        $returnDay = (int) date('j', strtotime($record['date_sent']));
    } else {
        $returnDay = null;
    }
    $returnBook = filter_var($_POST['return_book'] ?? null, FILTER_VALIDATE_INT);
    if ($returnBook !== false && $returnBook !== null && $returnBook >= 1 && $returnBook <= 15) {
        $returnBook = $record['book_number'];
    } else {
        $returnBook = null;
    }
    redirect_to(incoming_list_return_query(
        'list',
        $record['record_year'],
        $returnMonth,
        $returnDay,
        $returnBook,
        $_POST['return_search'] ?? null,
        null,
        $_POST['return_priority'] ?? null
    ));
}

function route_incoming_record(PDO $database, array $account): never
{
    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    $nextOffice = $_POST['next_office'] ?? null;
    $actionTaken = $_POST['action_taken'] ?? null;
    if (
        $recordId === false
        || $recordId === null
        || $recordId <= 0
        || !is_string($nextOffice)
        || !is_string($actionTaken)
        || trim($actionTaken) === ''
        || strlen(trim($actionTaken)) > 2000
    ) {
        flash_message('Choose a valid incoming record and next office, and enter the action taken.');
        redirect_to('incoming_view=list');
    }
    $actionTaken = trim($actionTaken);

    try {
        $database->beginTransaction();
        $findRecord = $database->prepare(
            'SELECT current_office FROM incoming_records WHERE id = :id FOR UPDATE'
        );
        $findRecord->execute(['id' => $recordId]);
        $currentOffice = $findRecord->fetchColumn();
        if (!is_string($currentOffice) || $currentOffice !== incoming_account_office($account)) {
            $database->rollBack();
            flash_message('This document is not currently assigned to your office.');
            redirect_to('incoming_view=list');
        }
        if (!in_array($nextOffice, INCOMING_ROUTE_STEPS[$currentOffice] ?? [], true)) {
            $database->rollBack();
            flash_message('That route is not valid for your office.');
            redirect_to('incoming_view=list');
        }

        $database->prepare(
            'UPDATE incoming_records SET current_office = :current_office WHERE id = :id'
        )->execute([
            'current_office' => $nextOffice,
            'id' => $recordId,
        ]);
        $database->prepare(
            'INSERT INTO incoming_routes (record_id, from_office, to_office, action_taken, account_id, routed_at)
             VALUES (:record_id, :from_office, :to_office, :action_taken, :account_id, :routed_at)'
        )->execute([
            'record_id' => $recordId,
            'from_office' => $currentOffice,
            'to_office' => $nextOffice,
            'action_taken' => $actionTaken,
            'account_id' => (int) $account['id'],
            'routed_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $database->commit();
    } catch (PDOException $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        error_log('Incoming record routing failed: ' . $error->getMessage());
        flash_message('The incoming record could not be routed. Please try again.');
        redirect_to('incoming_view=list');
    }

    flash_message('Incoming record routed to ' . $nextOffice . '.', 'success');
    redirect_to('incoming_view=list');
}

function comment_on_incoming_record(PDO $database, array $account): never
{
    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    $comment = $_POST['comment_text'] ?? null;
    $returnQuery = incoming_list_return_query(
        'logbook',
        $_POST['return_year'] ?? null,
        $_POST['return_month'] ?? null,
        $_POST['return_day'] ?? null,
        $_POST['return_book'] ?? null,
        $_POST['return_search'] ?? null,
        null,
        $_POST['return_priority'] ?? null
    );
    $returnTarget = $returnQuery
        . ($recordId !== false && $recordId !== null && $recordId > 0 ? '#incoming-record-' . $recordId : '');
    if (
        $recordId === false
        || $recordId === null
        || $recordId <= 0
        || !is_string($comment)
        || trim($comment) === ''
        || strlen(trim($comment)) > 2000
    ) {
        flash_message('Enter a comment of up to 2,000 characters.');
        redirect_to($returnTarget);
    }

    $comment = trim($comment);
    try {
        $recordStatement = $database->prepare(
            'SELECT id FROM incoming_records WHERE id = :id LIMIT 1'
        );
        $recordStatement->execute(['id' => $recordId]);
        if ($recordStatement->fetchColumn() === false) {
            flash_message('The incoming document could not be found.');
            redirect_to($returnTarget);
        }

        $commentStatement = $database->prepare(
            'INSERT INTO incoming_comments (record_id, account_id, comment_text, created_at)
             VALUES (:record_id, :account_id, :comment_text, :created_at)'
        );
        $commentStatement->execute([
            'record_id' => $recordId,
            'account_id' => (int) $account['id'],
            'comment_text' => $comment,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    } catch (PDOException $error) {
        error_log('Incoming document comment failed: ' . $error->getMessage());
        flash_message('Your comment could not be saved. Please try again.');
        redirect_to($returnTarget);
    }

    flash_message('Comment added to the document tracker.', 'success');
    redirect_to($returnTarget);
}
