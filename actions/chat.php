<?php
declare(strict_types=1);

function send_office_chat_message(PDO $database, array $account): never
{
    $accountId = (int) $account['id'];
    $recipientId = filter_var($_POST['recipient_id'] ?? null, FILTER_VALIDATE_INT);
    $message = $_POST['message_text'] ?? null;
    if (
        !can_use_office_chat($account)
        || $recipientId === false
        || $recipientId === null
        || $recipientId <= 0
        || !is_string($message)
        || trim($message) === ''
        || strlen(trim($message)) > 2000
    ) {
        flash_message('Choose an office contact and enter a message of up to 2,000 characters.');
        redirect_to('chat=1');
    }

    $contact = find_chat_contact($database, $accountId, $recipientId);
    if ($contact === null) {
        flash_message('That office contact could not be found.');
        redirect_to('chat=1');
    }

    try {
        $statement = $database->prepare(
            'INSERT INTO office_messages (sender_id, recipient_id, message_text, sent_at)
             VALUES (:sender_id, :recipient_id, :message_text, :sent_at)'
        );
        $statement->execute([
            'sender_id' => $accountId,
            'recipient_id' => $recipientId,
            'message_text' => trim($message),
            'sent_at' => gmdate('Y-m-d H:i:s'),
        ]);
    } catch (PDOException $error) {
        error_log('Office chat message could not be sent: ' . $error->getMessage());
        flash_message('Your message could not be sent. Please try again.');
        redirect_to('chat=1&with=' . $recipientId);
    }

    redirect_to('chat=1&with=' . $recipientId);
}
