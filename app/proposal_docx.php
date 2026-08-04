<?php
declare(strict_types=1);

require_once __DIR__ . '/proposal_helpers.php';

function dx(string $text): string
{
    return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function docx_text_runs(string $text, array $run = []): string
{
    $bold = !empty($run['bold']) ? '<w:b/>' : '';
    $italic = !empty($run['italic']) ? '<w:i/>' : '';
    $underline = !empty($run['underline']) ? '<w:u w:val="single"/>' : '';
    $size = max(8, (int) ($run['size'] ?? 10)) * 2;
    $color = preg_replace('/[^0-9A-F]/i', '', (string) ($run['color'] ?? '000000')) ?: '000000';
    $font = dx((string) ($run['font'] ?? 'Arial'));
    $rpr = "<w:rPr><w:rFonts w:ascii=\"{$font}\" w:hAnsi=\"{$font}\"/><w:sz w:val=\"{$size}\"/><w:szCs w:val=\"{$size}\"/><w:color w:val=\"{$color}\"/>{$bold}{$italic}{$underline}</w:rPr>";
    $parts = preg_split('/\n/', str_replace(["\r\n", "\r"], "\n", $text));
    $xml = '';
    foreach ($parts as $index => $part) {
        if ($index > 0) {
            $xml .= '<w:r>' . $rpr . '<w:br/></w:r>';
        }
        $xml .= '<w:r>' . $rpr . '<w:t xml:space="preserve">' . dx((string) $part) . '</w:t></w:r>';
    }
    return $xml;
}

function docx_paragraph(string $text = '', array $options = [], array $run = []): string
{
    $align = in_array(($options['align'] ?? ''), ['left', 'center', 'right', 'both'], true) ? (string) $options['align'] : 'left';
    $before = max(0, (int) ($options['before'] ?? 0));
    $after = max(0, (int) ($options['after'] ?? 120));
    $line = max(180, (int) ($options['line'] ?? 276));
    $left = max(0, (int) ($options['left'] ?? 0));
    $firstLine = (int) ($options['firstLine'] ?? 0);
    $keepNext = !empty($options['keepNext']) ? '<w:keepNext/>' : '';
    $keepLines = !empty($options['keepLines']) ? '<w:keepLines/>' : '';
    $pageBreak = !empty($options['pageBreakBefore']) ? '<w:pageBreakBefore/>' : '';
    $indent = ($left > 0 || $firstLine !== 0) ? '<w:ind w:left="' . $left . '" w:firstLine="' . $firstLine . '"/>' : '';
    $shade = !empty($options['shade']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . dx((string) $options['shade']) . '"/>' : '';
    $border = !empty($options['bottomBorder']) ? '<w:pBdr><w:bottom w:val="single" w:sz="8" w:space="1" w:color="' . dx((string) $options['bottomBorder']) . '"/></w:pBdr>' : '';
    return '<w:p><w:pPr><w:jc w:val="' . $align . '"/><w:spacing w:before="' . $before . '" w:after="' . $after . '" w:line="' . $line . '" w:lineRule="auto"/>' . $indent . $keepNext . $keepLines . $pageBreak . $shade . $border . '</w:pPr>' . docx_text_runs($text, $run) . '</w:p>';
}

function docx_page_break(): string
{
    return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
}

function docx_heading(string $number, string $title, int $level = 1): string
{
    $size = $level === 1 ? 13 : 11;
    $text = trim($number . ' ' . $title);
    return docx_paragraph($text, ['before' => $level === 1 ? 180 : 100, 'after' => 100, 'keepNext' => true], ['bold' => true, 'size' => $size, 'color' => '111111']);
}

function docx_bullet(string $text, int $level = 0): string
{
    return docx_paragraph('• ' . $text, ['left' => 360 + ($level * 260), 'firstLine' => -180, 'after' => 40], ['size' => 10]);
}

function docx_cell(string $content, array $options = []): string
{
    $width = max(300, (int) ($options['width'] ?? 2500));
    $fill = !empty($options['fill']) ? '<w:shd w:val="clear" w:color="auto" w:fill="' . dx((string) $options['fill']) . '"/>' : '';
    $vAlign = '<w:vAlign w:val="' . (!empty($options['vAlign']) ? dx((string) $options['vAlign']) : 'center') . '"/>';
    $margins = '<w:tcMar><w:top w:w="80" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="80" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tcMar>';
    $paragraph = str_starts_with($content, '<w:p>') ? $content : docx_paragraph($content, ['after' => 0], [
        'bold' => !empty($options['bold']),
        'size' => (int) ($options['size'] ?? 9),
        'color' => (string) ($options['color'] ?? '000000'),
    ]);
    return '<w:tc><w:tcPr><w:tcW w:w="' . $width . '" w:type="dxa"/>' . $fill . $vAlign . $margins . '</w:tcPr>' . $paragraph . '</w:tc>';
}

function docx_table(array $rows, array $widths, array $options = []): string
{
    $borderColor = dx((string) ($options['borderColor'] ?? '6F7F8C'));
    $tableWidth = array_sum($widths);
    $xml = '<w:tbl><w:tblPr><w:tblW w:w="' . $tableWidth . '" w:type="dxa"/><w:tblLayout w:type="fixed"/><w:tblBorders>';
    foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $edge) {
        $xml .= '<w:' . $edge . ' w:val="single" w:sz="6" w:space="0" w:color="' . $borderColor . '"/>';
    }
    $xml .= '</w:tblBorders><w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="80" w:type="dxa"/><w:bottom w:w="60" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>';
    foreach ($widths as $w) {
        $xml .= '<w:gridCol w:w="' . (int) $w . '"/>';
    }
    $xml .= '</w:tblGrid>';
    foreach ($rows as $rowIndex => $row) {
        $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
        foreach ($widths as $cellIndex => $width) {
            $cell = $row[$cellIndex] ?? '';
            if (is_array($cell)) {
                $cell['width'] = $width;
                $xml .= docx_cell((string) ($cell['content'] ?? ''), $cell);
            } else {
                $xml .= docx_cell((string) $cell, ['width' => $width]);
            }
        }
        $xml .= '</w:tr>';
    }
    return $xml . '</w:tbl>' . docx_paragraph('', ['after' => 50]);
}

function docx_key_value_table(array $pairs): string
{
    $rows = [];
    foreach ($pairs as $label => $value) {
        $rows[] = [
            ['content' => strtoupper((string) $label), 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true, 'size' => 9],
            ['content' => (string) $value, 'bold' => true, 'size' => 9],
        ];
    }
    return docx_table($rows, [2350, 7000], ['borderColor' => '607080']);
}

function docx_split_lines(string $text): array
{
    $lines = preg_split('/\n+/', str_replace(["\r\n", "\r"], "\n", trim($text)));
    return array_values(array_filter(array_map('trim', $lines), static fn($line) => $line !== ''));
}

function docx_service_block(array $service, int $index): string
{
    $currency = ($service['currency'] ?? '') === 'USD' ? 'USD' : 'PHP';
    $pricing = proposal_pricing_basis_label((string) ($service['pricingBasis'] ?? 'perTrainee'));
    $participantText = (int) ($service['learnersPerSession'] ?? 0) . ' requested learner(s) per session × ' . (int) ($service['sessions'] ?? 1) . ' session(s) = ' . (int) ($service['requestedSlots'] ?? 0) . ' requested learner slot(s)';
    $rows = [
        [
            ['content' => 'COURSE / SERVICE', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => (string) ($service['course'] ?? '') . ((string) ($service['code'] ?? '') !== '' ? ' (' . $service['code'] . ')' : ''), 'bold' => true],
        ],
        [
            ['content' => 'BUSINESS UNIT', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => (string) ($service['unit'] ?? '') . ((string) ($service['category'] ?? '') !== '' ? ' | ' . $service['category'] : '')],
        ],
        [
            ['content' => 'DURATION', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => (string) ($service['duration'] ?? 'To be confirmed')],
        ],
        [
            ['content' => 'SCHEDULE', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => (string) ($service['schedule'] ?? 'To be confirmed')],
        ],
        [
            ['content' => 'MODE OF TRAINING', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => trim((string) ($service['mode'] ?? '')) . (((string) ($service['venue'] ?? '')) !== '' ? ' | ' . $service['venue'] : '')],
        ],
        [
            ['content' => 'NUMBER OF PARTICIPANTS', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => $participantText],
        ],
    ];
    $inclusionLines = docx_split_lines((string) ($service['inclusions'] ?? ''));
    $inclusionXml = '';
    if ($inclusionLines) {
        foreach ($inclusionLines as $line) {
            $inclusionXml .= docx_bullet(ltrim($line, "•- \t"));
        }
    } else {
        $inclusionXml = docx_bullet('No inclusions entered. Complete this section before issuing the proposal.');
    }
    $rateXml = docx_paragraph('Rate: ' . proposal_money((float) ($service['unitPrice'] ?? 0), $currency) . ' | ' . $pricing, ['after' => 55], ['bold' => true, 'size' => 10]);
    $rateXml .= docx_paragraph('Requested learner slots: ' . (int) ($service['requestedSlots'] ?? 0), ['after' => 55], ['size' => 9]);
    if ((float) ($service['discount'] ?? 0) > 0) {
        $rateXml .= docx_paragraph('Discount: ' . number_format((float) $service['discount'], 2) . '%', ['after' => 55], ['size' => 9]);
    }
    $rateXml .= docx_paragraph('Service total: ' . proposal_money((float) ($service['total'] ?? 0), $currency), ['after' => 0], ['bold' => true, 'size' => 10, 'color' => '243F6F']);
    $xml = docx_paragraph('Service ' . $index, ['before' => 110, 'after' => 60, 'keepNext' => true], ['bold' => true, 'size' => 11, 'color' => '243F6F']);
    $xml .= docx_table($rows, [2450, 6900], ['borderColor' => '607080']);
    $xml .= docx_table([
        [
            ['content' => 'SERVICE PACKAGE', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'TUITION FEE / RATE', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'SERVICES & INCLUSIONS', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ],
        [
            ['content' => docx_paragraph((string) ($service['packageName'] ?? 'SERVICE PACKAGE'), ['align' => 'center', 'after' => 0], ['bold' => true, 'size' => 10])],
            ['content' => $rateXml],
            ['content' => $inclusionXml],
        ],
    ], [2200, 2500, 4650], ['borderColor' => '607080']);
    foreach (['requirements' => 'Participant Requirements and Verification Notes', 'remarks' => 'Remarks'] as $key => $label) {
        $value = trim((string) ($service[$key] ?? ''));
        if ($value === '') {
            continue;
        }
        $xml .= docx_paragraph($label, ['before' => 40, 'after' => 30, 'keepNext' => true], ['bold' => true, 'size' => 10]);
        foreach (docx_split_lines($value) as $line) {
            $xml .= docx_bullet(ltrim($line, "•- \t"));
        }
    }
    return $xml;
}

function docx_bank_table(string $heading, array $bank): string
{
    $xml = docx_paragraph($heading, ['before' => 100, 'after' => 50, 'keepNext' => true], ['bold' => true, 'size' => 10, 'underline' => true]);
    $xml .= docx_table([
        [['content' => 'Bank', 'bold' => true, 'fill' => 'E8F1F7'], (string) ($bank['bank'] ?? '')],
        [['content' => 'Account Name', 'bold' => true, 'fill' => 'E8F1F7'], (string) ($bank['accountName'] ?? '')],
        [['content' => 'Account No.', 'bold' => true, 'fill' => 'E8F1F7'], (string) ($bank['accountNumber'] ?? '')],
        [['content' => 'Bank Address', 'bold' => true, 'fill' => 'E8F1F7'], (string) ($bank['bankAddress'] ?? '')],
        [['content' => 'SWIFT Code', 'bold' => true, 'fill' => 'E8F1F7'], (string) ($bank['swift'] ?? '')],
    ], [1900, 7450], ['borderColor' => '8A9AA6']);
    return $xml;
}

function docx_section_text(string $headingNumber, string $heading, string $text): string
{
    if (trim($text) === '') {
        return '';
    }
    $xml = docx_heading($headingNumber, $heading);
    foreach (preg_split('/\n\s*\n/', trim($text)) as $para) {
        $xml .= docx_paragraph(trim((string) $para), ['align' => 'both', 'after' => 110], ['size' => 10]);
    }
    return $xml;
}

function proposal_document_xml(array $data, array $record, bool $final): string
{
    $meta = (array) ($data['meta'] ?? []);
    $type = ($meta['templateType'] ?? '') === 'facility' ? 'facility' : 'course';
    $status = (string) ($record['status'] ?? 'draft');
    $isDraft = !$final || !in_array($status, ['approved', 'issued', 'accepted'], true);
    $title = trim((string) ($meta['documentTitle'] ?? proposal_type_label($type)));
    $client = trim((string) ($meta['clientCompany'] ?? 'CLIENT'));
    $program = trim((string) ($meta['programTitle'] ?? 'TRAINING AND CAPABILITY SERVICES'));
    $documentId = trim((string) ($record['document_id'] ?? $meta['documentId'] ?? ''));
    $version = trim((string) ($meta['versionNumber'] ?? '1.0'));
    $body = '';

    if ($type === 'facility') {
        $body .= docx_paragraph(strtoupper($title), ['align' => 'center', 'before' => 950, 'after' => 360, 'keepLines' => true], ['bold' => true, 'size' => 30]);
        $body .= docx_paragraph(strtoupper($program), ['align' => 'center', 'before' => 160, 'after' => 300, 'keepLines' => true], ['bold' => true, 'size' => 22]);
        $body .= docx_paragraph('OF', ['align' => 'center', 'before' => 80, 'after' => 180], ['size' => 14]);
    } else {
        $body .= docx_paragraph(strtoupper($title), ['align' => 'center', 'before' => 1200, 'after' => 560, 'keepLines' => true], ['bold' => true, 'size' => 32]);
        $body .= docx_paragraph('FOR', ['align' => 'center', 'before' => 80, 'after' => 240], ['size' => 16]);
    }
    $body .= docx_paragraph(strtoupper($client !== '' ? $client : 'CLIENT'), ['align' => 'center', 'before' => 80, 'after' => 560, 'keepLines' => true], ['bold' => true, 'size' => 26]);
    if ($isDraft) {
        $body .= docx_paragraph('DRAFT FOR INTERNAL REVIEW', ['align' => 'center', 'before' => 100, 'after' => 200, 'shade' => 'FFF3CD'], ['bold' => true, 'size' => 13, 'color' => '9C6500']);
    }
    $body .= docx_paragraph("COMPASS Training Center Inc.\nManila, Philippines", ['align' => 'center', 'before' => 300, 'after' => 180], ['size' => 11]);
    $body .= docx_table([
        [
            ['content' => 'Document Owner', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => (string) ($meta['documentOwner'] ?? 'COMPASS Training Center'), 'bold' => true],
            ['content' => 'Document ID', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => $documentId, 'bold' => true, 'color' => '0077C8'],
        ],
        [
            ['content' => 'Approved by', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => (string) ($meta['approvedBy'] ?? 'President')],
            ['content' => 'Related Document', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => (string) ($meta['relatedDocument'] ?? 'N/A')],
        ],
        [
            ['content' => 'Classification', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => (string) ($meta['classification'] ?? 'Confidential')],
            ['content' => 'Distribution', 'fill' => 'E8F1F7', 'bold' => true],
            ['content' => (string) ($meta['distribution'] ?? ('COMPASS & ' . $client))],
        ],
    ], [1600, 3000, 1600, 3150], ['borderColor' => '7E9AAA']);
    $body .= docx_page_break();

    $body .= docx_heading('1.0', 'VERSION HISTORY');
    $versionRows = [[
        ['content' => 'Version', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'Status', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'Date', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'Description', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'Author', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
    ]];
    foreach ((array) ($data['versionHistory'] ?? []) as $versionRow) {
        if (!is_array($versionRow)) {
            continue;
        }
        $versionRows[] = [
            (string) ($versionRow['version'] ?? ''),
            (string) ($versionRow['status'] ?? ''),
            (string) ($versionRow['date'] ?? ''),
            (string) ($versionRow['description'] ?? ''),
            (string) ($versionRow['author'] ?? ''),
        ];
    }
    if (count($versionRows) === 1) {
        $versionRows[] = [$version, (string) ($meta['versionStatus'] ?? 'Initial'), (string) ($meta['proposalDate'] ?? ''), (string) ($meta['versionDescription'] ?? $title), (string) ($meta['preparedBy'] ?? '')];
    }
    $body .= docx_table($versionRows, [900, 1300, 1500, 3700, 1950], ['borderColor' => '607080']);

    $body .= docx_section_text('2.0', 'SCOPE', (string) ($data['scope'] ?? ''));
    if ($type === 'facility') {
        $body .= docx_heading('3.0', 'PROGRAM');
        $body .= docx_paragraph('The confirmed program, itinerary, facility schedule, and participant list may be attached as an annex and shall form part of the final agreement.', ['align' => 'both'], ['size' => 10]);
        $serviceHeading = '4.0';
        $conditionHeading = '5.0';
    } else {
        $serviceHeading = '3.0';
        $conditionHeading = '4.0';
    }

    $body .= docx_heading($serviceHeading, 'COMPASS SERVICES OFFERED AND INVESTMENT COST');
    $body .= docx_key_value_table([
        'Client' => $client,
        'Representative' => (string) ($meta['clientRepresentative'] ?? ''),
        'Overall Schedule' => (string) ($meta['overallSchedule'] ?? 'To be confirmed'),
        'Location Preference' => (string) ($meta['locationPreference'] ?? 'To be confirmed'),
    ]);
    $services = (array) ($data['services'] ?? []);
    if (!$services) {
        $body .= docx_paragraph('No services have been selected. Add or edit service rows before issuing this proposal.', ['shade' => 'FFF3CD'], ['bold' => true, 'size' => 10, 'color' => '8A6500']);
    }
    foreach ($services as $index => $service) {
        if (is_array($service)) {
            $body .= docx_service_block($service, $index + 1);
        }
    }
    $addons = (array) ($data['addons'] ?? []);
    if ($addons) {
        $body .= docx_paragraph('Additional Services and Add-ons', ['before' => 160, 'after' => 70, 'keepNext' => true], ['bold' => true, 'size' => 12, 'color' => '243F6F']);
        $rows = [[
            ['content' => 'Business Unit', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'Add-on', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'Basis', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'Currency', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
            ['content' => 'Amount', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ]];
        foreach ($addons as $addon) {
            if (!is_array($addon)) {
                continue;
            }
            $currency = ($addon['currency'] ?? '') === 'USD' ? 'USD' : 'PHP';
            $rows[] = [(string) ($addon['unit'] ?? ''), (string) ($addon['name'] ?? ''), proposal_pricing_basis_label((string) ($addon['type'] ?? 'flat')), $currency, proposal_money((float) ($addon['total'] ?? 0), $currency)];
        }
        $body .= docx_table($rows, [1800, 3350, 1800, 1000, 1400], ['borderColor' => '607080']);
    }
    $totals = proposal_totals($data);
    $body .= docx_paragraph('Billing Summary by Business Unit and Currency', ['before' => 160, 'after' => 70, 'keepNext' => true], ['bold' => true, 'size' => 12, 'color' => '243F6F']);
    $summaryRows = [[
        ['content' => 'Business Unit', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'PHP', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
        ['content' => 'USD', 'fill' => '243F6F', 'color' => 'FFFFFF', 'bold' => true],
    ]];
    foreach ($totals['byUnit'] as $unit => $unitTotals) {
        $summaryRows[] = [(string) $unit, proposal_money((float) ($unitTotals['PHP'] ?? 0), 'PHP'), proposal_money((float) ($unitTotals['USD'] ?? 0), 'USD')];
    }
    $summaryRows[] = [
        ['content' => 'TOTALS, KEPT SEPARATE', 'fill' => 'E8F1F7', 'bold' => true],
        ['content' => proposal_money((float) $totals['PHP'], 'PHP'), 'fill' => 'E8F1F7', 'bold' => true],
        ['content' => proposal_money((float) $totals['USD'], 'USD'), 'fill' => 'E8F1F7', 'bold' => true],
    ];
    $body .= docx_table($summaryRows, [4750, 2300, 2300], ['borderColor' => '607080']);
    $body .= docx_paragraph((string) (($data['commercial']['rateNote'] ?? '')), ['after' => 120], ['italic' => true, 'size' => 9]);

    $conditions = (array) ($data['conditions'] ?? []);
    $body .= docx_heading($conditionHeading, 'CONDITIONS');
    foreach ([
        'safetySecurity' => 'SAFETY AND SECURITY',
        'logistics' => 'LOGISTICS',
        'cancellations' => 'CANCELLATIONS',
        'general' => 'GENERAL CONDITIONS',
        'compassResponsibilities' => 'COMPASS RESPONSIBILITIES',
        'clientResponsibilities' => 'CLIENT RESPONSIBILITIES',
        'forceMajeure' => 'FORCE MAJEURE',
        'disputeResolution' => 'DISPUTE RESOLUTION',
        'limitedLiability' => 'LIMITED LIABILITY',
    ] as $key => $label) {
        $value = trim((string) ($conditions[$key] ?? ''));
        if ($value === '') {
            continue;
        }
        $body .= docx_paragraph($label, ['before' => 100, 'after' => 40, 'keepNext' => true], ['bold' => true, 'size' => 10]);
        foreach (preg_split('/\n\s*\n/', $value) as $para) {
            $body .= docx_paragraph(trim((string) $para), ['align' => 'both', 'after' => 70], ['size' => 10]);
        }
    }

    $next = (int) floor((float) $conditionHeading) + 1;
    $commercial = (array) ($data['commercial'] ?? []);
    $paymentText = str_replace('the Client', $client, (string) ($commercial['paymentTerms'] ?? ''));
    $body .= docx_section_text($next . '.0', 'PAYMENT TERMS', $paymentText);
    $body .= docx_paragraph('Please see below bank account details for reference:', ['before' => 60, 'after' => 45], ['size' => 10]);
    $body .= docx_bank_table('Peso Account', (array) ($commercial['phpBank'] ?? []));
    if ((float) ($totals['USD'] ?? 0) > 0 || $type === 'facility') {
        $body .= docx_bank_table('Dollar Account', (array) ($commercial['usdBank'] ?? []));
    }
    if (trim((string) ($commercial['paymentAdviceEmails'] ?? '')) !== '') {
        $body .= docx_paragraph('Please take note that after depositing or wiring payment, the Client should send payment advice to ' . (string) $commercial['paymentAdviceEmails'] . ' or contact COMPASS so that the payment can be posted in the official record.', ['after' => 100], ['size' => 9]);
    }
    if (trim((string) ($commercial['validityText'] ?? '')) !== '') {
        $body .= docx_paragraph((string) $commercial['validityText'], ['after' => 100], ['italic' => true, 'size' => 9]);
    }

    $governance = (array) ($data['governance'] ?? []);
    $body .= docx_section_text((++$next) . '.0', 'STATEMENT OF CONFIDENTIALITY', (string) ($governance['confidentiality'] ?? ''));
    $body .= docx_section_text((++$next) . '.0', 'DATA PRIVACY PRINCIPLES', (string) ($governance['dataPrivacy'] ?? ''));
    $serviceText = trim((string) ($governance['serviceContactText'] ?? ''));
    $contactBits = array_values(array_filter([
        trim((string) ($governance['serviceContactName'] ?? '')),
        trim((string) ($governance['serviceContactTitle'] ?? '')),
        trim((string) ($governance['serviceContactMobile'] ?? '')),
        trim((string) ($governance['serviceContactEmail'] ?? '')),
    ], static fn($v) => $v !== ''));
    if ($contactBits) {
        $serviceText .= ($serviceText !== '' ? "\n\n" : '') . implode(' | ', $contactBits);
    }
    $body .= docx_section_text((++$next) . '.0', 'SERVICE', $serviceText);

    $sign = (array) ($data['signatories'] ?? []);
    $body .= docx_heading((++$next) . '.0', 'ACKNOWLEDGEMENT');
    $left = docx_paragraph((string) ($sign['compassOrganization'] ?? 'COMPASS Training Center Inc.'), ['after' => 900], ['bold' => true, 'size' => 10]);
    $left .= docx_paragraph("______________________________\n" . (string) ($sign['compassName'] ?? '') . "\n" . (string) ($sign['compassTitle'] ?? ''), ['after' => 0], ['bold' => true, 'size' => 10]);
    $right = docx_paragraph((string) ($sign['clientOrganization'] ?? $client), ['after' => 900], ['bold' => true, 'size' => 10]);
    $right .= docx_paragraph("______________________________\n" . (string) ($sign['clientName'] ?? '') . "\n" . (string) ($sign['clientTitle'] ?? ''), ['after' => 0], ['bold' => true, 'size' => 10]);
    $body .= docx_table([[['content' => $left], ['content' => $right]]], [4675, 4675], ['borderColor' => 'FFFFFF']);
    $witnesses = (array) ($sign['witnesses'] ?? []);
    if ($witnesses) {
        $body .= docx_paragraph('WITNESSES', ['align' => 'center', 'before' => 200, 'after' => 160, 'keepNext' => true], ['bold' => true, 'size' => 11]);
        $wRows = [];
        for ($i = 0; $i < count($witnesses); $i += 2) {
            $cells = [];
            foreach ([$witnesses[$i] ?? null, $witnesses[$i + 1] ?? null] as $w) {
                if (is_array($w)) {
                    $cells[] = ['content' => docx_paragraph("______________________________\n" . (string) ($w['name'] ?? '') . "\n" . (string) ($w['title'] ?? '') . "\n" . (string) ($w['organization'] ?? ''), ['after' => 0], ['bold' => true, 'size' => 9])];
                } else {
                    $cells[] = ['content' => ''];
                }
            }
            $wRows[] = $cells;
        }
        $body .= docx_table($wRows, [4675, 4675], ['borderColor' => 'FFFFFF']);
    }
    $body .= docx_paragraph((string) ($sign['executionDateText'] ?? ''), ['before' => 200, 'after' => 30], ['size' => 10]);
    $body .= docx_paragraph((string) ($sign['executionPlace'] ?? 'Manila, Philippines'), ['after' => 100], ['size' => 10]);

    if (trim((string) ($data['notes'] ?? '')) !== '') {
        $body .= docx_page_break();
        $body .= docx_heading('ANNEX A', 'ADDITIONAL NOTES');
        $body .= docx_paragraph((string) $data['notes'], ['align' => 'both'], ['size' => 10]);
    }
    if (trim((string) ($data['nextSteps'] ?? '')) !== '') {
        $body .= docx_heading('ANNEX B', 'NEXT STEPS');
        $body .= docx_paragraph((string) $data['nextSteps'], ['align' => 'both'], ['size' => 10]);
    }

    $sect = '<w:sectPr><w:headerReference w:type="default" r:id="rIdHeader"/><w:footerReference w:type="default" r:id="rIdFooter"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1150" w:right="850" w:bottom="900" w:left="850" w:header="280" w:footer="300" w:gutter="0"/><w:cols w:space="708"/><w:docGrid w:linePitch="360"/></w:sectPr>';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:wpc="http://schemas.microsoft.com/office/word/2010/wordprocessingCanvas" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:w10="urn:schemas-microsoft-com:office:word" xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:wpg="http://schemas.microsoft.com/office/word/2010/wordprocessingGroup" xmlns:wpi="http://schemas.microsoft.com/office/word/2010/wordprocessingInk" xmlns:wne="http://schemas.microsoft.com/office/word/2006/wordml" xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape" mc:Ignorable="w14 wp14"><w:body>' . $body . $sect . '</w:body></w:document>';
}

function proposal_header_xml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="6200000" cy="610000"/><wp:effectExtent l="0" t="0" r="0" b="0"/><wp:docPr id="1" name="COMPASS Proposal Header"/><wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="1" name="compass-proposal-header.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="6200000" cy="610000"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p></w:hdr>';
}

function proposal_footer_xml(int $year): string
{
    $field = static function (string $name): string {
        return '<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> ' . $name . ' </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>';
    };
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="8" w:space="1" w:color="16869B"/></w:pBdr><w:tabs><w:tab w:val="center" w:pos="4675"/><w:tab w:val="right" w:pos="9350"/></w:tabs><w:spacing w:before="60" w:after="0"/></w:pPr><w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="16"/><w:color w:val="23436A"/></w:rPr><w:t>© Copyright Reserved COMPASS ' . $year . '</w:t></w:r><w:r><w:tab/></w:r><w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="16"/><w:color w:val="23436A"/></w:rPr><w:t>CONFIDENTIAL</w:t></w:r><w:r><w:tab/></w:r><w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="16"/><w:color w:val="23436A"/></w:rPr><w:t xml:space="preserve">P. </w:t></w:r>' . $field('PAGE') . '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial"/><w:sz w:val="16"/><w:color w:val="23436A"/></w:rPr><w:t xml:space="preserve"> of </w:t></w:r>' . $field('NUMPAGES') . '</w:p></w:ftr>';
}

function proposal_styles_xml(): string
{
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:eastAsia="Arial" w:cs="Arial"/><w:sz w:val="20"/><w:szCs w:val="20"/><w:lang w:val="en-US"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="276" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style></w:styles>';
}

function proposal_create_docx(array $data, array $record, bool $final): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('The PHP Zip extension is required to generate DOCX files. Enable ext-zip on the server.');
    }
    $asset = COMPASS_ROOT . '/public/assets/compass-proposal-header.png';
    if (!is_file($asset)) {
        throw new RuntimeException('The COMPASS proposal header asset is missing.');
    }
    $tempBase = rtrim((string) config('app.temp_dir', sys_get_temp_dir()), DIRECTORY_SEPARATOR);
    if (!is_dir($tempBase) || !is_writable($tempBase)) {
        $tempBase = sys_get_temp_dir();
    }
    $work = $tempBase . '/compass-proposal-' . bin2hex(random_bytes(8));
    foreach (['', '/_rels', '/docProps', '/word', '/word/_rels', '/word/media'] as $suffix) {
        if (!mkdir($work . $suffix, 0700, true) && !is_dir($work . $suffix)) {
            throw new RuntimeException('Unable to create the DOCX working directory.');
        }
    }
    copy($asset, $work . '/word/media/compass-proposal-header.png');
    $year = (int) substr((string) (($data['meta']['proposalDate'] ?? gmdate('Y'))), 0, 4);
    if ($year < 2000 || $year > 2100) {
        $year = (int) gmdate('Y');
    }
    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/settings.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.settings+xml"/><Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>',
        'docProps/core.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>' . dx((string) ($record['title'] ?? 'COMPASS Service Proposal')) . '</dc:title><dc:creator>COMPASS Training Center Inc.</dc:creator><cp:lastModifiedBy>' . dx((string) ($record['owner_name'] ?? 'COMPASS')) . '</cp:lastModifiedBy><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:modified></cp:coreProperties>',
        'docProps/app.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>COMPASS Sales E-Detailer</Application><AppVersion>5.5</AppVersion><Company>COMPASS Training Center Inc.</Company></Properties>',
        'word/document.xml' => proposal_document_xml($data, $record, $final),
        'word/styles.xml' => proposal_styles_xml(),
        'word/settings.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:settings xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:zoom w:percent="100"/><w:updateFields w:val="true"/><w:defaultTabStop w:val="720"/><w:compat/></w:settings>',
        'word/header1.xml' => proposal_header_xml(),
        'word/footer1.xml' => proposal_footer_xml($year),
        'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdSettings" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/settings" Target="settings.xml"/><Relationship Id="rIdHeader" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/><Relationship Id="rIdFooter" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>',
        'word/_rels/header1.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/compass-proposal-header.png"/></Relationships>',
    ];
    foreach ($files as $relative => $content) {
        file_put_contents($work . '/' . $relative, $content);
    }
    $output = $tempBase . '/COMPASS_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($record['document_id'] ?? 'Service_Proposal')) . ($final ? '_FINAL' : '_DRAFT') . '.docx';
    $zip = new ZipArchive();
    if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Unable to create the DOCX file.');
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $local = substr($file->getPathname(), strlen($work) + 1);
        $zip->addFile($file->getPathname(), str_replace(DIRECTORY_SEPARATOR, '/', $local));
    }
    $zip->close();
    $remove = static function (string $dir) use (&$remove): void {
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $item) {
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path) ? $remove($path) : @unlink($path);
        }
        @rmdir($dir);
    };
    $remove($work);
    return $output;
}
