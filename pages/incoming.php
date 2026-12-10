<?php
$incomingPageDetails = [
    'dashboard' => [
        'title' => 'Dashboard',
        'description' => 'Review incoming records assigned to your office.',
    ],
    'entry' => [
        'title' => 'Incoming Entry',
        'description' => 'Register received correspondence and begin its Records Office route.',
    ],
    'list' => [
        'title' => $incomingRecordYear === null ? 'Incoming List' : $incomingRecordYear . ' Incoming Records',
        'description' => $incomingRecordYear === null
            ? 'Choose a year to review incoming records.'
            : 'Review incoming records assigned to ' . $incomingOffice . ' and route them to the next office.',
    ],
    'logbook' => [
        'title' => $incomingRecordYear === null ? 'Incoming Routing Slip' : 'Incoming Routing Slip · ' . $incomingRecordYear,
        'description' => $incomingRecordYear === null
            ? 'Choose a year to review incoming routes and actions.'
            : 'Track incoming documents across offices, including route history and actions taken.',
    ],
][$incomingView];
?>
<section class="dashboard-content outgoing-dashboard" aria-labelledby="incoming-title">
  <header class="dashboard-header">
    <div>
      <span class="welcome-back"><?= escape_html($incomingOffice) ?></span>
      <h1 id="incoming-title"><?= escape_html($incomingPageDetails['title']) ?></h1>
      <p><?= escape_html($incomingPageDetails['description']) ?></p>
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

  <?php if ($incomingView === 'dashboard'): ?>
    <?php require __DIR__ . '/incoming-dashboard.php'; ?>
  <?php elseif ($incomingView === 'entry'): ?>
    <?php require __DIR__ . '/incoming-entry.php'; ?>
  <?php else: ?>
    <?php require __DIR__ . '/incoming-list.php'; ?>
  <?php endif; ?>
</section>
