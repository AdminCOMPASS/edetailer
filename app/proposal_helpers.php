<?php
declare(strict_types=1);

require_once __DIR__ . '/proposal_defaults.php';

function proposal_catalog(): array
{
    static $catalog = null;
    if (is_array($catalog)) {
        return $catalog;
    }
    $path = COMPASS_ROOT . '/data/course_catalog.json';
    if (!is_file($path)) {
        throw new RuntimeException('Course catalogue data is missing.');
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Course catalogue data is invalid.');
    }
    $catalog = $decoded;
    return $catalog;
}

function proposal_accessible(array $auth, int $proposalId, bool $forUpdate = false): array
{
    $stmt = db()->prepare('SELECT p.*,u.display_name AS owner_name,u.username AS owner_username,a.display_name AS approved_by_name FROM service_proposals p LEFT JOIN users u ON u.id=p.owner_user_id LEFT JOIN users a ON a.id=p.approved_by_user_id WHERE p.id=? AND p.deleted_at IS NULL LIMIT 1');
    $stmt->execute([$proposalId]);
    $proposal = $stmt->fetch();
    if (!$proposal) {
        throw new HttpError(404, 'Service proposal not found.');
    }
    $isAdmin = $auth['user']['role'] === 'admin';
    $isOwner = (int) $proposal['owner_user_id'] === (int) $auth['user']['id'];
    $ownerId = $proposal['owner_user_id'] === null ? 0 : (int) $proposal['owner_user_id'];
    $canView = $isAdmin || $isOwner || ($ownerId > 0 && can_view_user($auth, $ownerId));
    if (!$canView) {
        throw new HttpError(403, 'You do not have permission to access this service proposal.');
    }
    if ($forUpdate && !$isOwner && !$isAdmin && !($ownerId > 0 && can_manage_user($auth, $ownerId))) {
        throw new HttpError(403, 'You may review this proposal but cannot edit it.');
    }
    if ($forUpdate && $auth['user']['role'] === 'presenter') {
        throw new HttpError(403, 'Presenter accounts have read-only access.');
    }
    return $proposal;
}

function proposal_statuses(): array
{
    return ['draft', 'for_review', 'approved', 'issued', 'accepted', 'declined', 'archived'];
}

function proposal_type_label(string $type): string
{
    return $type === 'facility' ? 'Facility Rental Service Agreement' : 'Training Service Proposal';
}

function proposal_money(float $value, string $currency): string
{
    return ($currency === 'USD' ? 'USD ' : 'PHP ') . number_format($value, 2, '.', ',');
}

function proposal_pricing_basis_label(string $basis): string
{
    return match ($basis) {
        'perSession' => 'Per session / batch',
        'flat' => 'Flat service fee',
        default => 'Per learner',
    };
}

function proposal_default_service_inclusions(array $service, array $addons, string $type): string
{
    $items = proposal_standard_inclusions($type, (string) ($service['unit'] ?? ''));
    foreach ($addons as $addon) {
        if (!is_array($addon)) {
            continue;
        }
        $addonUnit = trim((string) ($addon['unit'] ?? 'Shared / Corporate'));
        $serviceUnit = trim((string) ($service['unit'] ?? ''));
        $name = trim((string) ($addon['name'] ?? ''));
        if ($name !== '' && ($addonUnit === 'Shared / Corporate' || $addonUnit === $serviceUnit)) {
            $items[] = $name;
        }
    }
    $items = array_values(array_unique(array_filter(array_map('trim', $items), static fn($v) => $v !== '')));
    return implode("\n", $items);
}

function proposal_schedule_text(array $row): string
{
    $start = trim((string) ($row['scheduleStart'] ?? ''));
    $end = trim((string) ($row['scheduleEnd'] ?? ''));
    $time = trim((string) ($row['scheduleTime'] ?? ''));
    $notes = trim((string) ($row['scheduleNotes'] ?? ''));
    $dateText = 'To be confirmed';
    if ($start !== '' && $end !== '') {
        $dateText = $start . ' to ' . $end;
    } elseif ($start !== '' || $end !== '') {
        $dateText = $start !== '' ? $start : $end;
    }
    return implode(' | ', array_values(array_filter([$dateText, $time, $notes], static fn($v) => $v !== '')));
}

function proposal_row_total(array $row): array
{
    $learners = max(0, (int) round((float) ($row['learnersPerSession'] ?? $row['trainees'] ?? 0)));
    $sessions = max(1, (int) round((float) ($row['sessions'] ?? 1)));
    $slots = $learners * $sessions;
    $basis = in_array((string) ($row['pricingBasis'] ?? ''), ['perTrainee', 'perSession', 'flat'], true) ? (string) $row['pricingBasis'] : 'perTrainee';
    $rate = max(0, (float) ($row['unitPrice'] ?? 0));
    $discount = min(100, max(0, (float) ($row['discount'] ?? 0)));
    $courseAddon = max(0, (float) ($row['courseAddon'] ?? 0));
    $gross = match ($basis) {
        'perSession' => $rate * $sessions,
        'flat' => $rate,
        default => $rate * $slots,
    };
    $discountAmount = $gross * ($discount / 100);
    $total = max(0, $gross - $discountAmount + $courseAddon);
    return [
        'learnersPerSession' => $learners,
        'sessions' => $sessions,
        'requestedSlots' => $slots,
        'pricingBasis' => $basis,
        'unitPrice' => $rate,
        'discount' => $discount,
        'courseAddon' => $courseAddon,
        'gross' => $gross,
        'discountAmount' => $discountAmount,
        'total' => $total,
    ];
}

function proposal_addon_total(array $addon, int $totalSlots, int $totalSessions): array
{
    $type = in_array((string) ($addon['type'] ?? ''), ['flat', 'perTrainee', 'perSession'], true) ? (string) $addon['type'] : 'flat';
    $qty = max(0, (float) ($addon['qty'] ?? 1));
    $rate = max(0, (float) ($addon['amount'] ?? $addon['unitPrice'] ?? 0));
    $multiplier = match ($type) {
        'perTrainee' => $totalSlots,
        'perSession' => $totalSessions,
        default => $qty,
    };
    return ['type' => $type, 'qty' => $qty, 'unitPrice' => $rate, 'total' => $rate * $multiplier];
}

function proposal_defaults_from_state(array $state, string $type, array $auth): array
{
    $type = $type === 'facility' ? 'facility' : 'course';
    $catalog = proposal_catalog();
    $courses = is_array($catalog['courses'] ?? null) ? $catalog['courses'] : [];
    $client = is_array($state['client'] ?? null) ? $state['client'] : [];
    $rows = [];
    $totalSlots = 0;
    $totalSessions = 0;
    foreach ((array) ($state['packageRows'] ?? []) as $packageRow) {
        if (!is_array($packageRow)) {
            continue;
        }
        $index = max(0, (int) ($packageRow['courseIndex'] ?? 0));
        $course = is_array($courses[$index] ?? null) ? $courses[$index] : [];
        $calc = proposal_row_total($packageRow);
        $totalSlots += $calc['requestedSlots'];
        $totalSessions += $calc['sessions'];
        $currency = strtoupper((string) ($packageRow['currency'] ?? 'PHP')) === 'USD' ? 'USD' : 'PHP';
        $days = trim((string) ($course['days'] ?? ''));
        $duration = $days !== '' ? $days . (is_numeric($days) && (float) $days == 1.0 ? ' day' : ' days') : 'To be confirmed';
        $rows[] = [
            'unit' => (string) ($course['unit'] ?? 'Shared / Corporate'),
            'category' => (string) ($course['category'] ?? ''),
            'course' => (string) ($course['course'] ?? 'Custom service'),
            'code' => (string) ($course['code'] ?? ''),
            'duration' => $duration,
            'schedule' => proposal_schedule_text($packageRow),
            'mode' => (string) ($course['mode'] ?? 'To be confirmed'),
            'venue' => (string) ($course['branch'] ?? ($client['location'] ?? 'To be confirmed')),
            'learnersPerSession' => $calc['learnersPerSession'],
            'sessions' => $calc['sessions'],
            'requestedSlots' => $calc['requestedSlots'],
            'currency' => $currency,
            'pricingBasis' => $calc['pricingBasis'],
            'unitPrice' => $calc['unitPrice'],
            'discount' => $calc['discount'],
            'courseAddon' => $calc['courseAddon'],
            'total' => $calc['total'],
            'packageName' => $type === 'facility' ? 'STANDARD PACKAGE' : 'SERVICE PACKAGE',
            'inclusions' => '',
            'requirements' => (string) ($course['requirementsNote'] ?? ''),
            'remarks' => (string) ($packageRow['remarks'] ?? ''),
            'specFolder' => (string) ($course['specFolder'] ?? ''),
        ];
    }
    $addons = [];
    foreach ((array) ($state['addons'] ?? []) as $addon) {
        if (!is_array($addon)) {
            continue;
        }
        $calc = proposal_addon_total($addon, $totalSlots, $totalSessions);
        $addons[] = [
            'unit' => (string) ($addon['unit'] ?? 'Shared / Corporate'),
            'name' => (string) ($addon['name'] ?? 'Custom add-on'),
            'currency' => strtoupper((string) ($addon['currency'] ?? 'PHP')) === 'USD' ? 'USD' : 'PHP',
            'type' => $calc['type'],
            'qty' => $calc['qty'],
            'unitPrice' => $calc['unitPrice'],
            'total' => $calc['total'],
            'notes' => '',
        ];
    }
    foreach ($rows as &$serviceRow) {
        if (trim((string) ($serviceRow['inclusions'] ?? '')) === '') {
            $serviceRow['inclusions'] = proposal_default_service_inclusions($serviceRow, $addons, $type);
        }
    }
    unset($serviceRow);
    $defaults = proposal_template_defaults($type);
    $company = trim((string) ($client['company'] ?? ''));
    $representative = trim((string) ($client['representative'] ?? ''));
    $ae = trim((string) ($client['ae'] ?? '')) ?: (string) ($auth['user']['displayName'] ?? '');
    if (isset($defaults['witnesses'][2]) && is_array($defaults['witnesses'][2])) {
        $defaults['witnesses'][2]['name'] = $ae;
    }
    $proposalDate = trim((string) ($client['date'] ?? ''));
    if ($proposalDate === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $proposalDate) !== 1) {
        $proposalDate = gmdate('Y-m-d');
    }
    $validity = gmdate('Y-m-d', strtotime($proposalDate . ' +30 days'));
    $courseNames = array_values(array_filter(array_map(static fn($row) => trim((string) ($row['course'] ?? '')), array_slice($rows, 0, 3))));
    $scope = $defaults['scope'];
    if ($company !== '') {
        $scope = str_replace('the Client', $company, $scope);
    }
    $tna = is_array($state['tna'] ?? null) ? $state['tna'] : [];
    $tnaParts = array_values(array_filter([
        trim((string) ($tna['objectives'] ?? '')) !== '' ? 'Training objective: ' . trim((string) $tna['objectives']) : '',
        trim((string) ($tna['gaps'] ?? '')) !== '' ? 'Identified gap or requirement: ' . trim((string) $tna['gaps']) : '',
        trim((string) ($tna['expectedOutcomes'] ?? '')) !== '' ? 'Expected outcome: ' . trim((string) $tna['expectedOutcomes']) : '',
        trim((string) ($tna['participantCount'] ?? '')) !== '' ? 'Expected participants: ' . trim((string) $tna['participantCount']) : '',
        trim((string) ($tna['standards'] ?? '')) !== '' ? 'Applicable standard or compliance requirement: ' . trim((string) $tna['standards']) : '',
        trim((string) ($tna['preferredSchedule'] ?? '')) !== '' ? 'Preferred schedule: ' . trim((string) $tna['preferredSchedule']) : '',
    ]));
    if ($tnaParts) {
        $scope .= "\n\nThe following requirements were captured through the COMPASS Training Needs Analysis:\n" . implode("\n", array_map(static fn(string $item): string => '- ' . $item, $tnaParts));
    }
    return [
        'meta' => [
            'templateType' => $type,
            'documentId' => '',
            'documentTitle' => $type === 'facility' ? 'SERVICE AGREEMENT' : 'SERVICE PROPOSAL',
            'templateRevision' => $defaults['templateRevision'],
            'documentOwner' => $defaults['documentOwner'],
            'approvedBy' => $defaults['approvedBy'],
            'relatedDocument' => $defaults['relatedDocument'],
            'proposalDate' => $proposalDate,
            'validUntil' => $validity,
            'classification' => $defaults['classification'],
            'distribution' => $company !== '' ? 'COMPASS and ' . $company : $defaults['distribution'],
            'versionNumber' => '1.0',
            'versionStatus' => $defaults['versionStatus'],
            'versionDescription' => $defaults['versionDescription'],
            'preparedBy' => $ae,
            'preparedByTitle' => 'Account Executive',
            'clientCompany' => $company,
            'clientAddress' => '',
            'clientRepresentative' => $representative,
            'clientDesignation' => (string) ($client['designation'] ?? ''),
            'clientEmail' => (string) ($client['email'] ?? ''),
            'clientPhone' => (string) ($client['phone'] ?? ''),
            'programTitle' => $type === 'facility' ? 'FACILITY RENTAL AND SUPPORT SERVICES' : ($courseNames ? implode(', ', $courseNames) : 'TRAINING AND CAPABILITY SERVICES'),
            'overallSchedule' => (string) ($state['schedulePlanNotes'] ?? 'To be confirmed'),
            'locationPreference' => (string) ($client['location'] ?? ''),
            'purpose' => (string) ($client['purpose'] ?? ''),
        ],
        'versionHistory' => [[
            'version' => '1.0',
            'status' => 'Initial',
            'date' => $proposalDate,
            'description' => $type === 'facility' ? 'Facility Rental Service Agreement' : 'Service Proposal',
            'author' => $ae !== '' ? $ae : 'Account Executive',
        ]],
        'scope' => $scope,
        'services' => $rows,
        'addons' => $addons,
        'conditions' => [
            'general' => $defaults['generalConditions'],
            'compassResponsibilities' => $defaults['compassResponsibilities'],
            'clientResponsibilities' => $defaults['clientResponsibilities'],
            'safetySecurity' => $defaults['safetySecurity'],
            'logistics' => $defaults['logistics'],
            'cancellations' => $defaults['cancellations'],
            'forceMajeure' => $defaults['forceMajeure'],
            'disputeResolution' => $defaults['disputeResolution'],
            'limitedLiability' => $defaults['limitedLiability'],
        ],
        'commercial' => [
            'rateNote' => $defaults['rateNote'],
            'paymentTerms' => $defaults['paymentTerms'],
            'validityText' => $defaults['validityText'],
            'phpBank' => $defaults['phpBank'],
            'usdBank' => $defaults['usdBank'],
            'paymentAdviceEmails' => $defaults['paymentAdviceEmails'],
        ],
        'governance' => [
            'confidentiality' => $defaults['confidentiality'],
            'dataPrivacy' => $defaults['dataPrivacy'],
            'serviceContactText' => $defaults['serviceContactText'],
            'serviceContactName' => $ae,
            'serviceContactTitle' => 'Account Executive',
            'serviceContactMobile' => (string) ($client['phone'] ?? ''),
            'serviceContactEmail' => (string) ($auth['user']['email'] ?? ''),
        ],
        'signatories' => [
            'compassName' => $defaults['compassSignatoryName'],
            'compassTitle' => $defaults['compassSignatoryTitle'],
            'compassOrganization' => 'COMPASS Training Center Inc.',
            'clientName' => '',
            'clientTitle' => '',
            'clientOrganization' => $company,
            'witnesses' => $defaults['witnesses'],
            'executionDateText' => 'Done this ' . date('jS \o\f F Y', strtotime($proposalDate)),
            'executionPlace' => 'Manila, Philippines',
        ],
        'notes' => (string) ($client['notes'] ?? ''),
        'nextSteps' => (string) ($client['nextSteps'] ?? ''),
        'internalReviewNotes' => '',
    ];
}

function clean_proposal_text(mixed $value, int $max = 20000): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim((string) $value));
    if (mb_strlen($text) > $max) {
        $text = mb_substr($text, 0, $max);
    }
    return $text;
}

function normalize_proposal_data(array $data): array
{
    $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];
    $type = ($meta['templateType'] ?? '') === 'facility' ? 'facility' : 'course';
    $metaOut = [
        'templateType' => $type,
        'documentId' => clean_proposal_text($meta['documentId'] ?? '', 80),
        'documentTitle' => clean_proposal_text($meta['documentTitle'] ?? ($type === 'facility' ? 'SERVICE AGREEMENT' : 'SERVICE PROPOSAL'), 190),
        'templateRevision' => clean_proposal_text($meta['templateRevision'] ?? ($type === 'facility' ? 'COMPASS-SA-2026' : 'COMPASS-SP-2026'), 80),
        'documentOwner' => clean_proposal_text($meta['documentOwner'] ?? 'COMPASS Training Center', 190),
        'approvedBy' => clean_proposal_text($meta['approvedBy'] ?? 'President', 190),
        'relatedDocument' => clean_proposal_text($meta['relatedDocument'] ?? 'N/A', 190),
        'proposalDate' => clean_proposal_text($meta['proposalDate'] ?? gmdate('Y-m-d'), 20),
        'validUntil' => clean_proposal_text($meta['validUntil'] ?? '', 20),
        'classification' => clean_proposal_text($meta['classification'] ?? 'Confidential', 80),
        'distribution' => clean_proposal_text($meta['distribution'] ?? 'COMPASS and Client', 190),
        'versionNumber' => clean_proposal_text($meta['versionNumber'] ?? '1.0', 20),
        'versionStatus' => clean_proposal_text($meta['versionStatus'] ?? 'Initial', 80),
        'versionDescription' => clean_proposal_text($meta['versionDescription'] ?? proposal_type_label($type), 190),
        'preparedBy' => clean_proposal_text($meta['preparedBy'] ?? '', 190),
        'preparedByTitle' => clean_proposal_text($meta['preparedByTitle'] ?? 'Account Executive', 190),
        'clientCompany' => clean_proposal_text($meta['clientCompany'] ?? '', 190),
        'clientAddress' => clean_proposal_text($meta['clientAddress'] ?? '', 1000),
        'clientRepresentative' => clean_proposal_text($meta['clientRepresentative'] ?? '', 190),
        'clientDesignation' => clean_proposal_text($meta['clientDesignation'] ?? '', 190),
        'clientEmail' => clean_proposal_text($meta['clientEmail'] ?? '', 190),
        'clientPhone' => clean_proposal_text($meta['clientPhone'] ?? '', 100),
        'programTitle' => clean_proposal_text($meta['programTitle'] ?? '', 500),
        'overallSchedule' => clean_proposal_text($meta['overallSchedule'] ?? '', 2000),
        'locationPreference' => clean_proposal_text($meta['locationPreference'] ?? '', 500),
        'purpose' => clean_proposal_text($meta['purpose'] ?? '', 2000),
    ];
    $services = [];
    foreach (array_slice((array) ($data['services'] ?? []), 0, 200) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $currency = strtoupper((string) ($row['currency'] ?? 'PHP')) === 'USD' ? 'USD' : 'PHP';
        $calc = proposal_row_total($row);
        $services[] = [
            'unit' => clean_proposal_text($row['unit'] ?? 'Shared / Corporate', 100),
            'category' => clean_proposal_text($row['category'] ?? '', 150),
            'course' => clean_proposal_text($row['course'] ?? 'Custom service', 300),
            'code' => clean_proposal_text($row['code'] ?? '', 80),
            'duration' => clean_proposal_text($row['duration'] ?? 'To be confirmed', 150),
            'schedule' => clean_proposal_text($row['schedule'] ?? 'To be confirmed', 500),
            'mode' => clean_proposal_text($row['mode'] ?? 'To be confirmed', 150),
            'venue' => clean_proposal_text($row['venue'] ?? 'To be confirmed', 190),
            'learnersPerSession' => $calc['learnersPerSession'],
            'sessions' => $calc['sessions'],
            'requestedSlots' => $calc['requestedSlots'],
            'currency' => $currency,
            'pricingBasis' => $calc['pricingBasis'],
            'unitPrice' => $calc['unitPrice'],
            'discount' => $calc['discount'],
            'courseAddon' => $calc['courseAddon'],
            'total' => $calc['total'],
            'packageName' => clean_proposal_text($row['packageName'] ?? ($type === 'facility' ? 'STANDARD PACKAGE' : 'SERVICE PACKAGE'), 190),
            'inclusions' => clean_proposal_text($row['inclusions'] ?? '', 5000),
            'requirements' => clean_proposal_text($row['requirements'] ?? '', 5000),
            'remarks' => clean_proposal_text($row['remarks'] ?? '', 5000),
            'specFolder' => clean_proposal_text($row['specFolder'] ?? '', 1000),
        ];
    }
    $totalSlots = array_sum(array_column($services, 'requestedSlots'));
    $totalSessions = array_sum(array_column($services, 'sessions'));
    $addons = [];
    foreach (array_slice((array) ($data['addons'] ?? []), 0, 100) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $currency = strtoupper((string) ($row['currency'] ?? 'PHP')) === 'USD' ? 'USD' : 'PHP';
        $calc = proposal_addon_total($row, $totalSlots, $totalSessions);
        $addons[] = [
            'unit' => clean_proposal_text($row['unit'] ?? 'Shared / Corporate', 100),
            'name' => clean_proposal_text($row['name'] ?? 'Custom add-on', 300),
            'currency' => $currency,
            'type' => $calc['type'],
            'qty' => $calc['qty'],
            'unitPrice' => $calc['unitPrice'],
            'total' => $calc['total'],
            'notes' => clean_proposal_text($row['notes'] ?? '', 3000),
        ];
    }
    $sectionKeys = [
        'conditions' => ['general', 'compassResponsibilities', 'clientResponsibilities', 'safetySecurity', 'logistics', 'cancellations', 'forceMajeure', 'disputeResolution', 'limitedLiability'],
        'commercial' => ['rateNote', 'paymentTerms', 'validityText', 'paymentAdviceEmails'],
        'governance' => ['confidentiality', 'dataPrivacy', 'serviceContactText', 'serviceContactName', 'serviceContactTitle', 'serviceContactMobile', 'serviceContactEmail'],
    ];
    $versionHistory = [];
    foreach (array_slice((array) ($data['versionHistory'] ?? []), 0, 30) as $versionRow) {
        if (!is_array($versionRow)) {
            continue;
        }
        $versionHistory[] = [
            'version' => clean_proposal_text($versionRow['version'] ?? '', 30),
            'status' => clean_proposal_text($versionRow['status'] ?? '', 80),
            'date' => clean_proposal_text($versionRow['date'] ?? '', 30),
            'description' => clean_proposal_text($versionRow['description'] ?? '', 190),
            'author' => clean_proposal_text($versionRow['author'] ?? '', 190),
        ];
    }
    if (!$versionHistory) {
        $versionHistory[] = [
            'version' => $metaOut['versionNumber'],
            'status' => $metaOut['versionStatus'],
            'date' => $metaOut['proposalDate'],
            'description' => $metaOut['versionDescription'],
            'author' => $metaOut['preparedBy'],
        ];
    }
    foreach ($services as &$normalizedService) {
        if (trim((string) ($normalizedService['inclusions'] ?? '')) === '') {
            $normalizedService['inclusions'] = proposal_default_service_inclusions($normalizedService, $addons, $type);
        }
    }
    unset($normalizedService);
    $out = [
        'meta' => $metaOut,
        'versionHistory' => $versionHistory,
        'scope' => clean_proposal_text($data['scope'] ?? '', 30000),
        'services' => $services,
        'addons' => $addons,
    ];
    foreach ($sectionKeys as $section => $keys) {
        $source = is_array($data[$section] ?? null) ? $data[$section] : [];
        $out[$section] = [];
        foreach ($keys as $key) {
            $out[$section][$key] = clean_proposal_text($source[$key] ?? '', $key === 'paymentAdviceEmails' ? 1000 : 30000);
        }
    }
    foreach (['phpBank', 'usdBank'] as $bankKey) {
        $bank = is_array(($data['commercial'][$bankKey] ?? null)) ? $data['commercial'][$bankKey] : [];
        $out['commercial'][$bankKey] = [
            'bank' => clean_proposal_text($bank['bank'] ?? '', 190),
            'accountName' => clean_proposal_text($bank['accountName'] ?? '', 300),
            'accountNumber' => clean_proposal_text($bank['accountNumber'] ?? '', 100),
            'bankAddress' => clean_proposal_text($bank['bankAddress'] ?? '', 500),
            'swift' => clean_proposal_text($bank['swift'] ?? '', 100),
        ];
    }
    $sign = is_array($data['signatories'] ?? null) ? $data['signatories'] : [];
    $witnesses = [];
    foreach (array_slice((array) ($sign['witnesses'] ?? []), 0, 10) as $w) {
        if (!is_array($w)) {
            continue;
        }
        $witnesses[] = [
            'name' => clean_proposal_text($w['name'] ?? '', 190),
            'title' => clean_proposal_text($w['title'] ?? '', 190),
            'organization' => clean_proposal_text($w['organization'] ?? '', 190),
        ];
    }
    $out['signatories'] = [
        'compassName' => clean_proposal_text($sign['compassName'] ?? '', 190),
        'compassTitle' => clean_proposal_text($sign['compassTitle'] ?? '', 190),
        'compassOrganization' => clean_proposal_text($sign['compassOrganization'] ?? 'COMPASS Training Center Inc.', 190),
        'clientName' => clean_proposal_text($sign['clientName'] ?? '', 190),
        'clientTitle' => clean_proposal_text($sign['clientTitle'] ?? '', 190),
        'clientOrganization' => clean_proposal_text($sign['clientOrganization'] ?? $metaOut['clientCompany'], 190),
        'witnesses' => $witnesses,
        'executionDateText' => clean_proposal_text($sign['executionDateText'] ?? '', 300),
        'executionPlace' => clean_proposal_text($sign['executionPlace'] ?? 'Manila, Philippines', 190),
    ];
    $out['notes'] = clean_proposal_text($data['notes'] ?? '', 30000);
    $out['nextSteps'] = clean_proposal_text($data['nextSteps'] ?? '', 10000);
    $out['internalReviewNotes'] = clean_proposal_text($data['internalReviewNotes'] ?? '', 30000);
    return $out;
}

function proposal_totals(array $data): array
{
    $byCurrency = ['PHP' => 0.0, 'USD' => 0.0];
    $byUnit = [];
    foreach ((array) ($data['services'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $currency = ($row['currency'] ?? '') === 'USD' ? 'USD' : 'PHP';
        $unit = trim((string) ($row['unit'] ?? 'Shared / Corporate')) ?: 'Shared / Corporate';
        $total = max(0, (float) ($row['total'] ?? 0));
        $byCurrency[$currency] += $total;
        $byUnit[$unit][$currency] = ($byUnit[$unit][$currency] ?? 0) + $total;
    }
    foreach ((array) ($data['addons'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $currency = ($row['currency'] ?? '') === 'USD' ? 'USD' : 'PHP';
        $unit = trim((string) ($row['unit'] ?? 'Shared / Corporate')) ?: 'Shared / Corporate';
        $total = max(0, (float) ($row['total'] ?? 0));
        $byCurrency[$currency] += $total;
        $byUnit[$unit][$currency] = ($byUnit[$unit][$currency] ?? 0) + $total;
    }
    ksort($byUnit);
    return ['PHP' => $byCurrency['PHP'], 'USD' => $byCurrency['USD'], 'byUnit' => $byUnit];
}

function proposal_public(array $row, bool $withData = false): array
{
    $out = [
        'id' => (int) $row['id'],
        'visitRecordId' => $row['visit_record_id'] === null ? null : (int) $row['visit_record_id'],
        'ownerUserId' => $row['owner_user_id'] === null ? null : (int) $row['owner_user_id'],
        'ownerName' => (string) ($row['owner_name'] ?? ''),
        'ownerUsername' => (string) ($row['owner_username'] ?? ''),
        'templateType' => (string) $row['template_type'],
        'documentId' => (string) $row['document_id'],
        'title' => (string) $row['title'],
        'clientCompany' => (string) $row['client_company'],
        'clientRepresentative' => (string) $row['client_representative'],
        'status' => (string) $row['status'],
        'phpTotal' => (float) $row['php_total'],
        'usdTotal' => (float) $row['usd_total'],
        'version' => (int) $row['version'],
        'approvedByUserId' => $row['approved_by_user_id'] === null ? null : (int) $row['approved_by_user_id'],
        'approvedByName' => (string) ($row['approved_by_name'] ?? ''),
        'approvedAt' => db_to_iso($row['approved_at'] ?? null),
        'issuedAt' => db_to_iso($row['issued_at'] ?? null),
        'createdAt' => db_to_iso($row['created_at'] ?? null),
        'updatedAt' => db_to_iso($row['updated_at'] ?? null),
    ];
    if ($withData) {
        $decoded = json_decode((string) $row['proposal_json'], true);
        $out['data'] = is_array($decoded) ? $decoded : null;
    }
    return $out;
}
