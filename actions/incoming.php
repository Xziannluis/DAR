<?php
declare(strict_types=1);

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
                location_type, location_details, delivery_method, delivery_details,
                tdoc, addressee, date_sent, subject_matter, action_unit, remarks,
                released_by, letter_date, current_office, created_at
            ) VALUES (
                :account_id, :book_number, :record_number, :record_year, :source_origin,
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
            'INSERT INTO incoming_routes (record_id, from_office, to_office, account_id, routed_at)
             VALUES (:record_id, :from_office, :to_office, :account_id, :routed_at)'
        );
        $routeStatement->execute([
            'record_id' => $recordId,
            'from_office' => 'Records Office',
            'to_office' => 'Records Office',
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

function route_incoming_record(PDO $database, array $account): never
{
    $recordId = filter_var($_POST['record_id'] ?? null, FILTER_VALIDATE_INT);
    $nextOffice = $_POST['next_office'] ?? null;
    if ($recordId === false || $recordId === null || $recordId <= 0 || !is_string($nextOffice)) {
        flash_message('Choose a valid incoming record and next office.');
        redirect_to('incoming_view=list');
    }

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
            'INSERT INTO incoming_routes (record_id, from_office, to_office, account_id, routed_at)
             VALUES (:record_id, :from_office, :to_office, :account_id, :routed_at)'
        )->execute([
            'record_id' => $recordId,
            'from_office' => $currentOffice,
            'to_office' => $nextOffice,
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
