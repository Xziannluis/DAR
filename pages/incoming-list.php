<section class="outgoing-records-section" aria-labelledby="incoming-records-title">
  <div class="list-heading">
    <h2 id="incoming-records-title">Incoming records</h2>
    <span><?= count($incomingRecords) ?> recent records</span>
  </div>
  <?php if ($incomingRecords === []): ?>
    <p class="empty-records">Incoming records will appear here after they are entered.</p>
  <?php else: ?>
    <div class="outgoing-record-list">
      <?php foreach ($incomingRecords as $entry): ?>
        <?php
          $recordId = (int) $entry['id'];
          $currentOffice = (string) $entry['current_office'];
          $nextOffices = INCOMING_ROUTE_STEPS[$currentOffice] ?? [];
        ?>
        <article class="outgoing-record">
          <header class="outgoing-record-heading">
            <div>
              <h3 class="record-identifier">B<?= escape_html($entry['book_number']) ?> #<?= escape_html($entry['record_number']) ?></h3>
              <span class="role-badge role-incoming"><?= escape_html($currentOffice) ?></span>
            </div>
          </header>
          <dl class="record-details">
            <div><dt>Source / origin</dt><dd><?= escape_html($entry['source_origin']) ?></dd></div>
            <div><dt>Pages / folder / binder</dt><dd><?= escape_html($entry['location_type']) ?></dd></div>
            <div><dt>Messengerial service</dt><dd><?= escape_html($entry['delivery_method']) ?></dd></div>
            <div><dt>Type of docs</dt><dd><?= escape_html($entry['tdoc']) ?></dd></div>
            <div><dt>Addressee</dt><dd><?= escape_html($entry['addressee']) ?></dd></div>
            <div><dt>Date of letter</dt><dd><?= escape_html(date('M j, Y', strtotime((string) $entry['letter_date']))) ?></dd></div>
            <div><dt>Date received</dt><dd><?= escape_html(date('M j, Y', strtotime((string) $entry['date_sent']))) ?></dd></div>
            <div class="record-subject"><dt>Subject matters</dt><dd><?= escape_html($entry['subject_matter']) ?></dd></div>
            <div><dt>Action unit</dt><dd><?= escape_html($entry['action_unit']) ?></dd></div>
            <div><dt>Released by</dt><dd><?= escape_html($entry['released_by']) ?></dd></div>
            <div><dt>Remarks</dt><dd><?= escape_html($entry['remarks']) ?></dd></div>
            <div class="record-subject">
              <dt>Route history</dt>
              <dd>
                <ol class="incoming-route-history">
                  <?php foreach ($entry['route_history'] as $route): ?>
                    <li>
                      <?php if ($route['from_office'] === $route['to_office']): ?>
                        Registered at Records Office
                      <?php else: ?>
                        <?= escape_html($route['from_office']) ?> &rarr; <?= escape_html($route['to_office']) ?>
                      <?php endif; ?>
                      <small><?= escape_html($route['routed_by']) ?> · <?= escape_html(date('M j, Y g:i A', strtotime((string) $route['routed_at']))) ?></small>
                    </li>
                  <?php endforeach; ?>
                </ol>
              </dd>
            </div>
          </dl>
          <div class="record-images">
            <span>Attachments</span>
            <?php if ($entry['attachments'] !== []): ?>
              <?php foreach ($entry['attachments'] as $attachment): ?>
                <a href="incoming-image.php?id=<?= (int) $attachment['id'] ?>" target="_blank" rel="noopener"><?= escape_html($attachment['original_name']) ?></a>
              <?php endforeach; ?>
            <?php else: ?>
              <span>No attachments</span>
            <?php endif; ?>
          </div>
          <?php if ($nextOffices !== []): ?>
            <form class="incoming-route-form" method="post">
              <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
              <input type="hidden" name="action" value="route-incoming-record" />
              <input type="hidden" name="record_id" value="<?= $recordId ?>" />
              <label for="next-office-<?= $recordId ?>">Route from <?= escape_html($currentOffice) ?> to</label>
              <select id="next-office-<?= $recordId ?>" name="next_office" required>
                <option value="">Choose next office</option>
                <?php foreach ($nextOffices as $nextOffice): ?>
                  <option value="<?= escape_html($nextOffice) ?>"><?= escape_html($nextOffice) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="secondary-button" type="submit">Route record</button>
            </form>
          <?php else: ?>
            <p class="incoming-route-complete">Routing complete at <?= escape_html($currentOffice) ?>.</p>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
