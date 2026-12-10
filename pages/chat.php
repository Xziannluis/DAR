<section class="dashboard-content outgoing-dashboard office-chat-content" aria-labelledby="office-chat-title">
  <header class="dashboard-header">
    <div>
      <span class="welcome-back"><?= escape_html(account_role_label((string) $account['role'])) ?></span>
      <h1 id="office-chat-title">Private chat</h1>
      <p>Send a direct message to one office account. Conversations are one-to-one, not group chats.</p>
    </div>
    <div class="dashboard-header-actions">
      <button class="theme-toggle" type="button" aria-label="Toggle dark mode" aria-pressed="false" title="Toggle dark mode" data-theme-toggle>
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 3h6l1.2 4H7.8L9 3Z" fill="currentColor" /><path d="M8 7h8v11l-4 3-4-3V7Z" /><path d="M10 11h4M12 2V1M7 2 5.8 1M17 2l1.2-1" /></svg>
      </button>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
        <input type="hidden" name="action" value="sign-out" />
        <button class="secondary-button" type="submit">Sign out</button>
      </form>
    </div>
  </header>

  <?php if (is_array($flash)): ?>
    <p class="form-message" data-kind="<?= escape_html($flash['kind'] ?? 'error') ?>" role="status"><?= escape_html($flash['message'] ?? '') ?></p>
  <?php endif; ?>

  <div class="office-chat">
    <nav class="office-chat-contacts" aria-label="Office contacts">
      <h2>Office contacts</h2>
      <?php if ($chatContacts === []): ?>
        <p class="office-chat-empty">No other office accounts are available yet.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($chatContacts as $contact): ?>
            <?php $contactId = (int) $contact['id']; ?>
            <?php $contactUsername = (string) $contact['username']; ?>
            <?php $contactOfficeLabel = account_role_label((string) $contact['role']); ?>
            <li>
              <a href="index.php?chat=1&amp;with=<?= $contactId ?>" data-chat-contact-id="<?= $contactId ?>" data-chat-latest-message-id="<?= (int) $contact['latest_message_id'] ?>"<?= $chatRecipient !== null && (int) $chatRecipient['id'] === $contactId ? ' aria-current="page"' : '' ?>>
                <span class="office-chat-avatar" aria-hidden="true"><?= escape_html(strtoupper(substr($contactUsername, 0, 1))) ?></span>
                <span class="office-chat-contact-copy">
                  <strong><?= escape_html($contactUsername) ?></strong>
                  <?php if (strcasecmp(trim($contactUsername), trim($contactOfficeLabel)) !== 0): ?>
                    <small><?= escape_html($contactOfficeLabel) ?></small>
                  <?php endif; ?>
                </span>
                <span class="chat-unread-badge chat-contact-unread-badge" data-chat-contact-unread-badge="<?= $contactId ?>"<?= empty($chatUnreadCounts[$contactId]) ? ' hidden' : '' ?>><?= (int) ($chatUnreadCounts[$contactId] ?? 0) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </nav>

    <section class="office-chat-conversation" aria-label="Direct conversation">
      <?php if ($chatRecipient === null): ?>
        <div class="office-chat-placeholder">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H7l-3.5 2v-5A7.5 7.5 0 1 1 20 11.5Z" /><path d="M8 10h8M8 14h5" /></svg>
          <h2>Choose an office contact</h2>
          <p>Only you and the selected account can see this conversation.</p>
        </div>
      <?php else: ?>
        <?php $chatRecipientOfficeLabel = account_role_label((string) $chatRecipient['role']); ?>
        <header class="office-chat-conversation-heading">
          <span class="office-chat-avatar" aria-hidden="true"><?= escape_html(strtoupper(substr((string) $chatRecipient['username'], 0, 1))) ?></span>
          <div>
            <h2><?= escape_html($chatRecipient['username']) ?></h2>
            <?php if (strcasecmp(trim((string) $chatRecipient['username']), trim($chatRecipientOfficeLabel)) !== 0): ?>
              <p><?= escape_html($chatRecipientOfficeLabel) ?></p>
            <?php endif; ?>
          </div>
        </header>
        <ol class="office-chat-messages" aria-live="polite" data-chat-messages>
          <?php if ($chatMessages === []): ?>
            <li class="office-chat-no-messages">No messages yet. Start the conversation below.</li>
          <?php else: ?>
            <?php
            $chatUtcTimezone = new DateTimeZone('UTC');
            $chatDisplayTimezone = new DateTimeZone('Asia/Manila');
            ?>
            <?php foreach ($chatMessages as $message): ?>
              <?php
              $messageSentAt = (new DateTimeImmutable((string) $message['sent_at'], $chatUtcTimezone))
                  ->setTimezone($chatDisplayTimezone);
              ?>
              <?php $sentByCurrentAccount = (int) $message['sender_id'] === (int) $account['id']; ?>
              <li class="office-chat-message<?= $sentByCurrentAccount ? ' office-chat-message-own' : '' ?>">
                <p><?= nl2br(escape_html($message['message_text']), false) ?></p>
                <time datetime="<?= escape_html($messageSentAt->format(DateTimeInterface::ATOM)) ?>"><?= escape_html($messageSentAt->format('M j, Y g:i A')) ?></time>
              </li>
            <?php endforeach; ?>
          <?php endif; ?>
        </ol>
        <form class="office-chat-compose" method="post">
          <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
          <input type="hidden" name="action" value="send-office-chat-message" />
          <input type="hidden" name="recipient_id" value="<?= (int) $chatRecipient['id'] ?>" />
          <label for="office-chat-message">Message</label>
          <textarea id="office-chat-message" name="message_text" rows="3" maxlength="2000" placeholder="Write a message..." required></textarea>
          <button class="submit-button" type="submit"><span>Send message</span></button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</section>
