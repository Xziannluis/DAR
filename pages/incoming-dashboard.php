<section class="outgoing-summary dashboard-overview" aria-label="Incoming record overview">
  <div class="summary-card">
    <span class="summary-label">Total incoming records</span>
    <strong class="summary-count"><?= number_format($incomingRecordCount) ?></strong>
    <p>Incoming records registered in DAR-RMS</p>
  </div>

  <div class="dashboard-overview-side">
    <section class="recent-activity-card" aria-labelledby="incoming-recent-activity-title">
      <h2 id="incoming-recent-activity-title">Recent Activity</h2>
      <?php if ($incomingRecentEntries === []): ?>
        <p class="recent-activity-empty">Recent incoming records assigned to your office will appear here.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($incomingRecentEntries as $recentEntry): ?>
            <li>
              <span class="activity-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none"><rect x="3.5" y="5" width="13" height="11.5" rx="2" /><path d="M6.5 3.5v3M13.5 3.5v3M3.5 8.5h13" /></svg>
              </span>
              <span class="activity-copy">
                <strong>B<?= escape_html((string) $recentEntry['book_number']) ?> #<?= escape_html((string) $recentEntry['record_number']) ?></strong>
                <time datetime="<?= escape_html((string) $recentEntry['date_sent']) ?>"><?= escape_html(date('M j, Y', strtotime((string) $recentEntry['date_sent']))) ?></time>
              </span>
              <a class="activity-view-button" href="index.php?incoming_view=logbook">View</a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
</section>
