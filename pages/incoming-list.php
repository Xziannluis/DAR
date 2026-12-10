<?php
$incomingMonthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];
?>
<section class="outgoing-records-section" aria-labelledby="incoming-records-title">
  <?php if ($incomingEditId !== null): ?>
    <?php if ($incomingEditingEntry === null): ?>
      <p class="empty-records">That incoming record could not be found.</p>
    <?php else: ?>
      <?php require __DIR__ . '/incoming-edit.php'; ?>
    <?php endif; ?>
  <?php elseif (in_array($incomingView, ['list', 'logbook'], true) && $incomingRecordYear === null): ?>
    <div class="list-heading">
      <h2 id="incoming-records-title">Records by year</h2>
      <span><?= count($incomingYears) ?> <?= count($incomingYears) === 1 ? 'year' : 'years' ?></span>
    </div>
    <?php if ($incomingYears === []): ?>
      <p class="empty-records">Incoming records will appear here after they are entered.</p>
    <?php else: ?>
      <div class="year-card-grid">
        <?php foreach ($incomingYears as $yearGroup): ?>
          <a class="year-card" href="index.php?incoming_view=<?= escape_html($incomingView) ?>&amp;year=<?= (int) $yearGroup['record_year'] ?>">
            <span class="year-card-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none"><rect x="3.5" y="5" width="17" height="15.5" rx="2" /><path d="M7.5 3.5v3M16.5 3.5v3M3.5 9.5h17M8 13h2m4 0h2m-8 4h2" /></svg>
            </span>
            <span class="year-card-copy">
              <strong><?= escape_html($yearGroup['record_year']) ?></strong>
              <small><?= number_format((int) $yearGroup['record_count']) ?> <?= (int) $yearGroup['record_count'] === 1 ? 'record' : 'records' ?></small>
            </span>
            <span class="year-card-arrow" aria-hidden="true">&rsaquo;</span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php else: ?>
  <?php if (in_array($incomingView, ['list', 'logbook'], true)): ?>
    <div class="list-heading">
      <a class="year-list-back" href="index.php?incoming_view=<?= escape_html($incomingView) ?>">All years</a>
    </div>
  <?php endif; ?>
  <div class="list-heading">
    <h2 id="incoming-records-title"><?= $incomingView === 'logbook' ? $incomingRecordYear . ' Incoming Routing Slip' : ($incomingView === 'list' ? $incomingRecordYear . ' Incoming Records' : 'Recent incoming records') ?></h2>
    <span><?= count($incomingRecords) ?> <?= count($incomingRecords) === 1 ? 'record' : 'records' ?></span>
  </div>
  <?php if (in_array($incomingView, ['list', 'logbook'], true)): ?>
    <form class="month-filter incoming-tracker-filter" method="get" data-logbook-filters>
      <input type="hidden" name="incoming_view" value="<?= escape_html($incomingView) ?>" />
      <input type="hidden" name="year" value="<?= (int) $incomingRecordYear ?>" />
      <label class="record-filter-field">
        <span>Book</span>
        <select name="incoming_book">
          <option value="">All books</option>
          <?php for ($filterBook = 1; $filterBook <= 15; $filterBook++): ?>
            <option value="<?= $filterBook ?>"<?= $incomingBook === $filterBook ? ' selected' : '' ?>>Book <?= $filterBook ?></option>
          <?php endfor; ?>
        </select>
      </label>
      <label class="record-filter-field">
        <span>Priority / confidentiality</span>
        <select name="incoming_priority">
          <option value="">All priorities</option>
          <?php foreach (RECORD_PRIORITIES as $priorityValue => $priorityLabel): ?>
            <option value="<?= escape_html($priorityValue) ?>"<?= $incomingPriority === $priorityValue ? ' selected' : '' ?>><?= escape_html($priorityLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="record-filter-field">
        <span>Date received month</span>
        <select name="incoming_month">
          <option value="">All months</option>
          <?php foreach ($incomingMonthNames as $monthNumber => $monthName): ?>
            <option value="<?= $monthNumber ?>"<?= $incomingMonth === $monthNumber ? ' selected' : '' ?>><?= escape_html($monthName) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="record-filter-field">
        <span>Date received day</span>
        <select name="incoming_day">
          <option value="">All days</option>
          <?php for ($dayNumber = 1; $dayNumber <= 31; $dayNumber++): ?>
            <option value="<?= $dayNumber ?>"<?= $incomingDay === $dayNumber ? ' selected' : '' ?>><?= sprintf('%02d', $dayNumber) ?></option>
          <?php endfor; ?>
        </select>
      </label>
      <label class="record-filter-field">
        <span>Search documents</span>
        <input class="record-search-input" type="search" name="incoming_search" maxlength="100" value="<?= escape_html($incomingSearch) ?>" placeholder="Keywords, Doc. Control No., source, subject..." />
      </label>
    </form>
  <?php endif; ?>
  <?php if ($incomingRecords === []): ?>
    <p class="empty-records"><?= in_array($incomingView, ['list', 'logbook'], true) && ($incomingMonth !== null || $incomingDay !== null || $incomingBook !== null || $incomingSearch !== '' || $incomingPriority !== '') ? 'No records match the selected filters.' : 'Incoming records will appear here after they are entered.' ?></p>
  <?php else: ?>
    <?php if ($incomingView === 'list'): ?>
      <p class="year-record-count">Showing up to 100 incoming records<?= $incomingMonth !== null || $incomingDay !== null || $incomingBook !== null || $incomingSearch !== '' || $incomingPriority !== '' ? ' matching your filters' : '' ?>.</p>
      <div class="outgoing-record-list">
        <?php foreach ($incomingRecords as $entry): ?>
          <?php
            $recordId = (int) $entry['id'];
            $editUrl = 'index.php?' . incoming_list_return_query(
                $incomingView,
                $incomingRecordYear,
                $incomingMonth,
                $incomingDay,
                $incomingBook,
                $incomingSearch,
                $recordId,
                $incomingPriority
            );
            $currentOffice = (string) $entry['current_office'];
            $nextOffices = INCOMING_ROUTE_STEPS[$currentOffice] ?? [];
            $canRoute = $currentOffice === $incomingOffice && $nextOffices !== [];
            $locationLabels = ['pages' => 'Pages', 'folder' => 'Folder', 'binder' => 'Binder'];
            $locationType = (string) ($entry['location_type'] ?? '');
            $locationDetails = trim((string) ($entry['location_details'] ?? ''));
            $locationDisplay = isset($locationLabels[$locationType]) && $locationDetails !== ''
                ? $locationLabels[$locationType] . ': ' . $locationDetails
                : ($locationDetails !== '' ? $locationDetails : ($locationLabels[$locationType] ?? $locationType));
            $incomingServiceLabels = [
                'handcarry' => 'Handcarry',
                'email' => 'Email',
                'jrs' => 'JRS',
                'philpost' => 'PhilPost',
                'odts' => 'ODTS',
            ];
            $incomingMethods = array_filter(explode(',', (string) $entry['delivery_method']));
            $priorityLabel = RECORD_PRIORITIES[$entry['priority'] ?? 'not_urgent'] ?? 'Not urgent';
            $incomingDetails = json_decode((string) $entry['delivery_details'], true);
            if (!is_array($incomingDetails)) {
                $incomingDetails = $incomingMethods === []
                    ? []
                    : [$incomingMethods[0] => (string) $entry['delivery_details']];
            }
            $receivedVia = [];
            foreach ($incomingMethods as $method) {
                $methodLabel = $incomingServiceLabels[$method] ?? ucfirst($method);
                $methodDetails = $incomingDetails[$method] ?? '';
                if (is_array($methodDetails)) {
                    $detailParts = [];
                    if (trim((string) ($methodDetails['handcarry_name'] ?? '')) !== '') {
                        $detailParts[] = 'Handcarry name: ' . trim((string) $methodDetails['handcarry_name']);
                    }
                    if (trim((string) ($methodDetails['reference'] ?? '')) !== '') {
                        $detailParts[] = $methodLabel . ' reference: ' . trim((string) $methodDetails['reference']);
                    }
                    if (trim((string) ($methodDetails['receiver_name'] ?? '')) !== '') {
                        $detailParts[] = 'Received by: ' . trim((string) $methodDetails['receiver_name']);
                    }
                    $receivedVia[] = implode("\n", array_merge([$methodLabel], $detailParts));
                } else {
                    $details = trim((string) $methodDetails);
                    $receivedVia[] = $methodLabel . ($details === '' ? '' : "\n" . $details);
                }
            }
          ?>
          <article class="outgoing-record">
            <header class="outgoing-record-heading">
              <div>
                <h3 class="record-identifier"><?= escape_html($entry['record_number']) ?></h3>
              </div>
              <div class="record-actions">
                <?php if ($incomingOffice === 'Records Office'): ?>
                  <a class="record-action-edit" href="<?= escape_html($editUrl) ?>">Edit</a>
                <?php endif; ?>
                <button class="record-action-print" type="button" data-print-record>Print</button>
              </div>
            </header>
            <dl class="record-details">
              <div><dt>Source / origin</dt><dd><?= escape_html($entry['source_origin']) ?></dd></div>
              <div><dt>Pages / folder / binder</dt><dd><?= escape_html($locationDisplay) ?></dd></div>
              <div><dt>Delivered through</dt><dd><?= $receivedVia === [] ? 'Not recorded' : nl2br(escape_html(implode("\n", $receivedVia)), false) ?></dd></div>
              <div><dt>Priority / confidentiality</dt><dd><?= escape_html($priorityLabel) ?></dd></div>
              <div><dt>Type of documents</dt><dd><?= escape_html($entry['tdoc']) ?></dd></div>
              <div><dt>Addressee</dt><dd><?= escape_html($entry['addressee']) ?></dd></div>
              <div class="record-date-group">
                <div><dt>Date of letter</dt><dd><?= escape_html(date('M j, Y', strtotime((string) $entry['letter_date']))) ?></dd></div>
                <div><dt>Date received</dt><dd><?= escape_html(date('M j, Y', strtotime((string) $entry['date_sent']))) ?></dd></div>
              </div>
              <div class="record-subject"><dt>Subject matter</dt><dd><?= escape_html($entry['subject_matter']) ?></dd></div>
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
            <?php if ($canRoute): ?>
              <form class="incoming-route-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
                <input type="hidden" name="action" value="route-incoming-record" />
                <input type="hidden" name="record_id" value="<?= $recordId ?>" />
                <label for="next-office-card-<?= $recordId ?>">Route to</label>
                <select id="next-office-card-<?= $recordId ?>" name="next_office" required>
                  <option value="">Choose office</option>
                  <?php foreach ($nextOffices as $nextOffice): ?>
                    <option value="<?= escape_html($nextOffice) ?>"><?= escape_html($nextOffice) ?></option>
                  <?php endforeach; ?>
                </select>
                <label for="action-taken-card-<?= $recordId ?>">Action taken</label>
                <textarea id="action-taken-card-<?= $recordId ?>" name="action_taken" rows="2" maxlength="2000" required></textarea>
                <button class="secondary-button" type="submit">Route record</button>
              </form>
            <?php elseif ($nextOffices === []): ?>
              <p class="incoming-route-complete">Routing complete at <?= escape_html($currentOffice) ?>.</p>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
    <div class="logbook-table-scroll incoming-table-scroll">
      <table class="logbook-table incoming-table">
        <thead>
          <tr>
            <th scope="col">Doc. Control No.</th>
            <th scope="col">Priority / confidentiality</th>
            <th scope="col">Date received</th>
            <th scope="col">Source / origin</th>
            <th scope="col">Subject</th>
            <?php if ($incomingView === 'logbook'): ?>
              <th scope="col">From</th>
              <th scope="col">To</th>
              <th scope="col">Action taken</th>
            <?php endif; ?>
            <th scope="col">Current office</th>
            <th scope="col">Attachments</th>
            <?php if ($incomingView !== 'logbook'): ?>
              <th scope="col">Next action</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($incomingRecords as $entry): ?>
            <?php
              $recordId = (int) $entry['id'];
              $currentOffice = (string) $entry['current_office'];
              $nextOffices = INCOMING_ROUTE_STEPS[$currentOffice] ?? [];
              $routeHistory = $entry['route_history'];
              $transferHistory = array_values(array_filter($routeHistory, static fn (array $route): bool => !(
                  $route['from_office'] === 'Records Office' && $route['to_office'] === 'Records Office'
              )));
              $activityRoutes = $transferHistory;
              if ($activityRoutes === [] && $routeHistory !== []) {
                  $lastRoute = $routeHistory[count($routeHistory) - 1];
                  if ($lastRoute['from_office'] === $lastRoute['to_office'] && $lastRoute['to_office'] === 'Records Office') {
                      $lastRoute['from_office'] = '—';
                  }
                  $activityRoutes[] = $lastRoute;
              }
              $activityRows = [];
              $activitySequence = 0;
              foreach ($activityRoutes as $route) {
                  $activityRows[] = [
                      'type' => 'route',
                      'timestamp' => (string) $route['routed_at'],
                      'sequence' => $activitySequence++,
                      'from_office' => (string) $route['from_office'],
                      'to_office' => (string) $route['to_office'],
                      'action_taken' => (string) $route['action_taken'],
                  ];
              }
              foreach ($entry['comments'] as $comment) {
                  $activityRows[] = [
                      'type' => 'comment',
                      'timestamp' => (string) $comment['created_at'],
                      'sequence' => $activitySequence++,
                      'comment_office' => incoming_account_office(['role' => $comment['commented_by_role']]) ?? 'Incoming office',
                      'commented_by' => (string) $comment['commented_by'],
                      'comment_text' => (string) $comment['comment_text'],
                  ];
              }
              usort($activityRows, static function (array $left, array $right): int {
                  $timestampOrder = strcmp($left['timestamp'], $right['timestamp']);
                  return $timestampOrder !== 0 ? $timestampOrder : $left['sequence'] - $right['sequence'];
              });
              if ($activityRows === []) {
                  $activityRows[] = ['type' => 'empty'];
              }
              $activityRowCount = count($activityRows);
              $canRoute = $incomingView !== 'logbook'
                  && $currentOffice === $incomingOffice
                  && $nextOffices !== [];
            ?>
              <?php if ($incomingView === 'logbook'): ?>
                <?php foreach ($activityRows as $activityIndex => $activity): ?>
                  <?php $isFirstActivityRow = $activityIndex === 0; ?>
                  <tr<?= $isFirstActivityRow ? ' id="incoming-record-' . $recordId . '"' : '' ?>>
                    <?php if ($isFirstActivityRow): ?>
                      <td class="incoming-record-number" rowspan="<?= $activityRowCount ?>">
                        <strong><?= escape_html($entry['record_number']) ?></strong>
                        <span><?= escape_html($entry['tdoc']) ?></span>
                        <button class="secondary-button incoming-routing-slip-print" type="button" data-print-routing-slip="<?= $recordId ?>">Print routing slip</button>
                        <?php
                        $routingSlipUtcTimezone = new DateTimeZone('UTC');
                        $routingSlipDisplayTimezone = new DateTimeZone('Asia/Manila');
                        ?>
                        <article class="incoming-routing-slip-sheet" id="incoming-routing-slip-<?= $recordId ?>" aria-hidden="true">
                          <header class="routing-slip-letterhead">
                            <strong>DEPARTMENT OF AGRARIAN REFORM</strong>
                            <strong>Caraga Regional Office XIII</strong>
                            <strong>Document Tracking System</strong>
                            <h1>ROUTING SLIP</h1>
                          </header>
                          <section class="routing-slip-details">
                            <div class="routing-slip-field">
                              <strong>Doc. Control No.:</strong>
                              <span><?= escape_html($entry['record_number']) ?></span>
                            </div>
                            <div class="routing-slip-field">
                              <strong>Date Received:</strong>
                              <span><?= escape_html($entry['date_sent']) ?></span>
                            </div>
                            <div class="routing-slip-field">
                              <strong>Date of Letter:</strong>
                              <span><?= escape_html($entry['letter_date']) ?></span>
                            </div>
                            <div class="routing-slip-field">
                              <strong>Received From:</strong>
                              <span><?= escape_html($entry['source_origin']) ?></span>
                            </div>
                            <div class="routing-slip-subject">
                              <strong>Subject:</strong>
                              <span><?= nl2br(escape_html($entry['subject_matter']), false) ?></span>
                            </div>
                          </section>
                          <table class="routing-slip-activity">
                            <thead>
                              <tr>
                                <th scope="col">DATE</th>
                                <th scope="col">FROM</th>
                                <th scope="col">TO</th>
                                <th scope="col">ACTION REQUIRED/REQUESTED</th>
                              </tr>
                            </thead>
                            <tbody>
                              <?php if ($activityRoutes === []): ?>
                                <tr><td>&nbsp;</td><td></td><td></td><td></td></tr>
                              <?php else: ?>
                                <?php foreach ($activityRoutes as $route): ?>
                                  <?php
                                  $routeDate = (new DateTimeImmutable((string) $route['routed_at'], $routingSlipUtcTimezone))
                                      ->setTimezone($routingSlipDisplayTimezone);
                                  ?>
                                  <tr>
                                    <td><?= escape_html($routeDate->format('M j, Y')) ?></td>
                                    <td><?= escape_html($route['from_office']) ?></td>
                                    <td><?= escape_html($route['to_office']) ?></td>
                                    <td><?= trim((string) $route['action_taken']) === '' ? '—' : nl2br(escape_html($route['action_taken']), false) ?></td>
                                  </tr>
                                <?php endforeach; ?>
                              <?php endif; ?>
                            </tbody>
                          </table>
                        </article>
                      </td>
                      <td rowspan="<?= $activityRowCount ?>"><?= escape_html(RECORD_PRIORITIES[$entry['priority'] ?? 'not_urgent'] ?? 'Not urgent') ?></td>
                      <td rowspan="<?= $activityRowCount ?>"><?= escape_html(date('M j, Y', strtotime((string) $entry['date_sent']))) ?></td>
                      <td rowspan="<?= $activityRowCount ?>"><?= escape_html($entry['source_origin']) ?></td>
                      <td rowspan="<?= $activityRowCount ?>"><?= escape_html($entry['subject_matter']) ?></td>
                    <?php endif; ?>
                    <td>
                      <?php if ($activity['type'] === 'route'): ?>
                        <?= escape_html($activity['from_office']) ?>
                        <small class="incoming-activity-time"><?= escape_html(date('M j, Y g:i A', strtotime($activity['timestamp']))) ?></small>
                      <?php elseif ($activity['type'] === 'comment'): ?>
                        <?= escape_html($activity['comment_office']) ?>
                        <small class="incoming-activity-time"><?= escape_html(date('M j, Y g:i A', strtotime($activity['timestamp']))) ?></small>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($activity['type'] === 'route'): ?>
                        <?= escape_html($activity['to_office']) ?>
                        <small class="incoming-activity-time"><?= escape_html(date('M j, Y g:i A', strtotime($activity['timestamp']))) ?></small>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td class="incoming-action-cell">
                      <?php if ($activity['type'] === 'route'): ?>
                        <p class="incoming-activity-action"><?= trim($activity['action_taken']) === ''
                            ? 'No routing action recorded.'
                            : escape_html($activity['action_taken']) ?></p>
                      <?php elseif ($activity['type'] === 'comment'): ?>
                        <small class="incoming-activity-time">By <?= escape_html($activity['commented_by']) ?></small>
                        <p class="incoming-activity-comment"><?= escape_html($activity['comment_text']) ?></p>
                      <?php else: ?>
                        No routing activity recorded.
                      <?php endif; ?>
                    </td>
                    <?php if ($isFirstActivityRow): ?>
                      <td rowspan="<?= $activityRowCount ?>"><span class="role-badge role-incoming"><?= escape_html($currentOffice) ?></span></td>
                    <?php endif; ?>
                    <?php if ($isFirstActivityRow): ?>
                      <td rowspan="<?= $activityRowCount ?>">
                        <?php if ($entry['attachments'] !== []): ?>
                          <?php foreach ($entry['attachments'] as $attachment): ?>
                            <a class="incoming-attachment-link" href="incoming-image.php?id=<?= (int) $attachment['id'] ?>" target="_blank" rel="noopener"><?= escape_html($attachment['original_name']) ?></a>
                          <?php endforeach; ?>
                        <?php else: ?>
                          No attachments
                        <?php endif; ?>
                      </td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr id="incoming-record-<?= $recordId ?>">
                  <td class="incoming-record-number">
                    <strong><?= escape_html($entry['record_number']) ?></strong>
                    <span><?= escape_html($entry['tdoc']) ?></span>
                  </td>
                  <td><?= escape_html(RECORD_PRIORITIES[$entry['priority'] ?? 'not_urgent'] ?? 'Not urgent') ?></td>
                  <td><?= escape_html(date('M j, Y', strtotime((string) $entry['date_sent']))) ?></td>
                  <td><?= escape_html($entry['source_origin']) ?></td>
                  <td><?= escape_html($entry['subject_matter']) ?></td>
                  <td><span class="role-badge role-incoming"><?= escape_html($currentOffice) ?></span></td>
                  <td>
                    <?php if ($entry['attachments'] !== []): ?>
                      <?php foreach ($entry['attachments'] as $attachment): ?>
                        <a class="incoming-attachment-link" href="incoming-image.php?id=<?= (int) $attachment['id'] ?>" target="_blank" rel="noopener"><?= escape_html($attachment['original_name']) ?></a>
                      <?php endforeach; ?>
                    <?php else: ?>
                      No attachments
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($canRoute): ?>
                      <form class="incoming-route-form" method="post">
                        <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
                        <input type="hidden" name="action" value="route-incoming-record" />
                        <input type="hidden" name="record_id" value="<?= $recordId ?>" />
                        <label for="next-office-<?= $recordId ?>">Route to</label>
                        <select id="next-office-<?= $recordId ?>" name="next_office" required>
                          <option value="">Choose office</option>
                          <?php foreach ($nextOffices as $nextOffice): ?>
                            <option value="<?= escape_html($nextOffice) ?>"><?= escape_html($nextOffice) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <label for="action-taken-<?= $recordId ?>">Action taken</label>
                        <textarea id="action-taken-<?= $recordId ?>" name="action_taken" rows="2" maxlength="2000" required></textarea>
                        <button class="secondary-button" type="submit">Route record</button>
                      </form>
                    <?php elseif ($nextOffices === []): ?>
                      Routing complete at <?= escape_html($currentOffice) ?>.
                    <?php else: ?>
                      Awaiting action from <?= escape_html($currentOffice) ?>.
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  <?php endif; ?>
  <?php endif; ?>
</section>
