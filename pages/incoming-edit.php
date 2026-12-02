<?php
$currentYear = (int) date('Y');
$firstYear = min($currentYear, (int) $incomingEditingEntry['record_year']);
$lastYear = max($currentYear + OUTGOING_YEAR_RANGE, (int) $incomingEditingEntry['record_year']);
$returnQuery = incoming_list_return_query(
    'list',
    $incomingRecordYear,
    $incomingMonth,
    $incomingDay,
    $incomingBook,
    $incomingSearch
);
$returnUrl = 'index.php?' . $returnQuery;
$deliveryLabels = [
    'handcarry' => 'Handcarry',
    'email' => 'Email',
    'jrs' => 'JRS',
    'philpost' => 'PhilPost',
    'odts' => 'ODTS',
];
$selectedDeliveryMethods = array_values(array_filter(explode(',', (string) $incomingEditingEntry['delivery_method'])));
$deliveryDetailsByMethod = json_decode((string) $incomingEditingEntry['delivery_details'], true);
if (!is_array($deliveryDetailsByMethod)) {
    $deliveryDetailsByMethod = $selectedDeliveryMethods === []
        ? []
        : [$selectedDeliveryMethods[0] => (string) $incomingEditingEntry['delivery_details']];
}
$locationLabels = ['pages' => 'Pages', 'folder' => 'Folder', 'binder' => 'Binder'];
$storedLocationType = (string) $incomingEditingEntry['location_type'];
$storedLocationDetails = trim((string) $incomingEditingEntry['location_details']);
$locationValue = isset($locationLabels[$storedLocationType]) && $storedLocationDetails !== ''
    ? $locationLabels[$storedLocationType] . ': ' . $storedLocationDetails
    : ($storedLocationDetails !== '' ? $storedLocationDetails : $storedLocationType);
?>
<div class="list-heading">
  <h2 id="incoming-records-title">Update incoming record <?= escape_html($incomingEditingEntry['record_number']) ?></h2>
  <a class="year-list-back" href="<?= escape_html($returnUrl) ?>">Back to list</a>
</div>
<p class="year-record-count">Attachments and route history remain unchanged.</p>
<form class="account-form outgoing-entry-form" method="post">
  <input type="hidden" name="csrf_token" value="<?= escape_html(csrf_token()) ?>" />
  <input type="hidden" name="action" value="update-incoming-record" />
  <input type="hidden" name="record_id" value="<?= (int) $incomingEditingEntry['id'] ?>" />
  <input type="hidden" name="return_year" value="<?= (int) $incomingRecordYear ?>" />
  <input type="hidden" name="return_month" value="<?= $incomingMonth ?? '' ?>" />
  <input type="hidden" name="return_day" value="<?= $incomingDay ?? '' ?>" />
  <input type="hidden" name="return_book" value="<?= $incomingBook ?? '' ?>" />
  <input type="hidden" name="return_search" value="<?= escape_html($incomingSearch) ?>" />
  <div class="outgoing-fields">
    <div class="form-field">
      <label for="edit-incoming-book-number">Select book</label>
      <select id="edit-incoming-book-number" name="book_number" required>
        <?php for ($book = 1; $book <= 15; $book++): ?>
          <option value="<?= $book ?>"<?= (int) $incomingEditingEntry['book_number'] === $book ? ' selected' : '' ?>>Book <?= $book ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-field">
      <label for="edit-incoming-record-number">Doc. Control No.</label>
      <input id="edit-incoming-record-number" name="record_number" type="text" maxlength="100" value="<?= escape_html($incomingEditingEntry['record_number']) ?>" required />
    </div>
    <div class="form-field">
      <label for="edit-incoming-record-year">Year</label>
      <select id="edit-incoming-record-year" name="record_year" required>
        <?php for ($year = $firstYear; $year <= $lastYear; $year++): ?>
          <option value="<?= $year ?>"<?= (int) $incomingEditingEntry['record_year'] === $year ? ' selected' : '' ?>><?= $year ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div class="form-field">
      <label for="edit-incoming-source-origin">Source / origin</label>
      <input id="edit-incoming-source-origin" name="source_origin" type="text" maxlength="200" value="<?= escape_html($incomingEditingEntry['source_origin']) ?>" required />
    </div>
    <div class="form-field">
      <label for="edit-incoming-location">Pages / folder / binder</label>
      <input id="edit-incoming-location" name="location_type" type="text" maxlength="200" value="<?= escape_html($locationValue) ?>" required />
    </div>
    <div class="form-field">
      <label for="edit-incoming-delivery-method">Messengerial service</label>
      <div id="edit-incoming-delivery-service-rows" class="service-picker-rows" data-service-picker data-initial-methods="<?= escape_html(json_encode($selectedDeliveryMethods, JSON_THROW_ON_ERROR)) ?>" data-initial-details="<?= escape_html(json_encode($deliveryDetailsByMethod, JSON_THROW_ON_ERROR)) ?>">
        <div class="service-picker-row service-picker-fallback">
          <select name="delivery_methods[]" required>
            <?php if ($selectedDeliveryMethods === []): ?><option value="" selected disabled>Choose a messengerial service</option><?php endif; ?>
            <?php foreach ($deliveryLabels as $method => $label): ?>
              <option value="<?= escape_html($method) ?>"<?= $selectedDeliveryMethods !== [] && $selectedDeliveryMethods[0] === $method ? ' selected' : '' ?>><?= escape_html($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button class="secondary-button add-service-button" type="button" data-add-service="edit-incoming-delivery-service-rows" hidden>Add another messengerial service</button>
    </div>
    <div class="form-field">
      <label for="edit-incoming-tdoc">Type of docs</label>
      <select id="edit-incoming-tdoc" name="tdoc" required>
        <?php if (!in_array($incomingEditingEntry['tdoc'], OUTGOING_DOCUMENT_TYPES, true)): ?>
          <option value="<?= escape_html($incomingEditingEntry['tdoc']) ?>" selected><?= escape_html($incomingEditingEntry['tdoc']) ?> (existing value)</option>
        <?php endif; ?>
        <?php foreach (OUTGOING_DOCUMENT_TYPES as $documentType): ?>
          <option value="<?= escape_html($documentType) ?>"<?= $incomingEditingEntry['tdoc'] === $documentType ? ' selected' : '' ?>><?= escape_html($documentType) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-field">
      <label for="edit-incoming-addressee">Addressee</label>
      <input id="edit-incoming-addressee" name="addressee" type="text" maxlength="200" value="<?= escape_html($incomingEditingEntry['addressee']) ?>" required />
    </div>
    <div class="outgoing-date-fields">
      <div class="form-field">
        <label for="edit-incoming-letter-date">Date of letter</label>
        <input id="edit-incoming-letter-date" name="letter_date" type="date" value="<?= escape_html($incomingEditingEntry['letter_date']) ?>" required />
      </div>
      <div class="form-field">
        <label for="edit-incoming-date-received">Date received</label>
        <input id="edit-incoming-date-received" name="date_sent" type="date" value="<?= escape_html($incomingEditingEntry['date_sent']) ?>" required />
      </div>
    </div>
    <div class="form-field">
      <label for="edit-incoming-action-unit">Action unit</label>
      <input id="edit-incoming-action-unit" name="action_unit" type="text" maxlength="200" value="<?= escape_html($incomingEditingEntry['action_unit'] ?? '') ?>" />
    </div>
    <div class="form-field">
      <label for="edit-incoming-released-by">Released by</label>
      <input id="edit-incoming-released-by" name="released_by" type="text" maxlength="200" value="<?= escape_html($incomingEditingEntry['released_by'] ?? '') ?>" />
    </div>
    <div class="form-field outgoing-field-wide">
      <label for="edit-incoming-remarks">Remarks</label>
      <input id="edit-incoming-remarks" name="remarks" type="text" maxlength="2000" value="<?= escape_html($incomingEditingEntry['remarks'] ?? '') ?>" />
    </div>
    <div class="form-field outgoing-field-wide">
      <label for="edit-incoming-subject-matter">Subject matter</label>
      <textarea id="edit-incoming-subject-matter" name="subject_matter" rows="3" maxlength="2000" required><?= escape_html($incomingEditingEntry['subject_matter']) ?></textarea>
    </div>
  </div>
  <?php if ($incomingEditingEntry['attachments'] !== []): ?>
    <div class="edit-attachments">
      <strong>Current attachments</strong>
      <?php foreach ($incomingEditingEntry['attachments'] as $attachment): ?>
        <a href="incoming-image.php?id=<?= (int) $attachment['id'] ?>" target="_blank" rel="noopener"><?= escape_html($attachment['original_name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="edit-form-actions">
    <button class="submit-button" type="submit"><span>Save changes</span></button>
    <a class="secondary-button edit-cancel" href="<?= escape_html($returnUrl) ?>">Cancel</a>
  </div>
</form>
