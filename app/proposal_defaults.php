<?php
declare(strict_types=1);

/**
 * Centrally approved editable defaults for formal COMPASS proposals.
 * The generated document remains a draft until reviewed through the hosted
 * approval workflow. Local programmers may revise these defaults only after
 * the responsible COMPASS reviewers approve a new template revision.
 */
function proposal_template_defaults(string $type): array
{
    $common = [
        'templateRevision' => 'COMPASS-SP-2026',
        'documentOwner' => 'COMPASS Training Center',
        'approvedBy' => 'President',
        'relatedDocument' => 'N/A',
        'classification' => 'Confidential',
        'distribution' => 'COMPASS & Client',
        'versionStatus' => 'Initial',
        'versionDescription' => 'Service Proposal',
        'scope' => 'This Service Proposal aims to provide the Client with the selected COMPASS training, capability, and support services based on the identified learner requirements, tentative schedules, delivery arrangements, and approved commercial terms.',
        'generalConditions' => "All schedules remain tentative until confirmed in writing by COMPASS. Course delivery, instructor and facility availability, participant prerequisites, medical and documentary requirements, practical exercises, assessments, certification scope, taxes, and accreditation or regulatory requirements remain subject to final verification.\n\nOnly the learner slots requested by the Client are billed for per-learner offerings. Unused capacity may be offered to other clients. PHP and USD charges are quoted, billed, and settled separately and are not automatically converted or combined.",
        'safetySecurity' => "a. COMPASS will provide the applicable safety and security measures within the confirmed training venue or COMPASS facility.\n\nb. Participants and accompanying Client personnel shall comply with site rules, instructor directions, required personal protective equipment, medical fitness requirements, and emergency procedures.\n\nc. COMPASS shall not be liable for an illness or medical condition not arising from the approved training activities. Hospitalization due to a pre-existing condition shall be at the expense of the participant or Client, with prior notice to the Client Representative. COMPASS may provide reasonable transportation assistance to a nearby hospital.\n\nd. COMPASS may conduct inspections of facilities and equipment before and after use. The Client and participants shall be responsible for verified damage arising from misuse, negligence, or non-compliance with facility rules.",
        'logistics' => "a. Transportation, accommodation, meals, insurance, lecture rooms, workshops, equipment, and other logistical support are included only when expressly stated in the Services and Inclusions section.\n\nb. COMPASS shall advise the Client of confirmed reporting times, pick-up arrangements, venue assignments, and other itinerary details. The Client shall ensure that participants are informed and present at the agreed assembly or reporting point.\n\nc. Delays or changes to the confirmed itinerary shall be communicated to the Client as soon as practicable to minimize disruption.",
        'cancellations' => "a. All cancellations, postponements, participant replacements, and rescheduling requests shall be made in writing.\n\nb. Should transportation or training services be cancelled or postponed due to fortuitous events or acts of God, acts of war, civil disturbance, riots, mutiny, social unrest, government restrictions, safety risks, or other similar events that cannot reasonably be prevented, the parties shall coordinate further arrangements for rescheduling or adjustment of the affected services.",
        'paymentTerms' => "The Statement of Account (SOA) will be sent to the Client and covered by the following payment terms:\n\na. Billing statements and invoices shall be addressed to the Client.\n\nb. Unless otherwise approved in writing, the Client shall pay the exclusive rates within thirty (30) working days from issuance of the billing statement. Payment for the services shall be addressed to COMPASS Training Center, Inc.\n\nc. PHP and USD amounts shall be invoiced and settled separately using the applicable COMPASS bank account. Applicable taxes, withholding taxes, bank charges, and documentary requirements shall follow the final commercial agreement and applicable law.",
        'rateNote' => 'NOTE: The above rates may change with prior written notice depending on required adjustments, final inclusions, taxes, availability, and approved commercial terms. PHP and USD amounts remain separate.',
        'confidentiality' => 'The content of this Service Proposal, including any notes, schedules, commercial information, and attachments, will be treated in strict confidence and will not be disclosed to any third party without the written consent of the provider, except when disclosure is required by law or an authorized regulator.',
        'dataPrivacy' => 'The parties shall process personal data pursuant to the Philippine Data Privacy Act of 2012, applicable rules of the National Privacy Commission, and other applicable data-protection requirements. Personal data shall be used only for legitimate training, enrollment, assessment, certification, billing, safety, and contractual purposes.',
        'serviceContactText' => 'Should you have concerns related to this proposal, its implementation, or the services of COMPASS Training Center Inc. in general, please coordinate with COMPASS Training Group through the assigned Account Executive or the COMPASS Sales and Marketing team.',
        'validityText' => 'This proposal is valid for thirty (30) calendar days from the proposal date unless a different validity period is stated or approved in writing.',
        'clientResponsibilities' => 'The Client shall provide complete and accurate participant information, required identification, medical and prerequisite documents, authorized billing details, and final attendance confirmation within the agreed lead time. The Client shall ensure that participants understand and comply with the applicable training, safety, and facility requirements.',
        'compassResponsibilities' => 'COMPASS shall provide the confirmed training or facility services, qualified personnel, approved learning or operational resources, and the stated services and inclusions, subject to the final schedule, applicable standards, and agreed commercial terms.',
        'forceMajeure' => 'Neither party shall be liable for delay or non-performance caused by events beyond its reasonable control. The affected party shall promptly notify the other party, and the parties shall coordinate appropriate mitigation, rescheduling, modification, or termination of the affected service.',
        'limitedLiability' => 'COMPASS shall not be liable for indirect, incidental, special, or consequential losses. Any liability arising from the confirmed services shall be limited to the extent permitted by law and the applicable insurance coverage, except in cases of gross negligence or willful misconduct.',
        'disputeResolution' => 'The parties shall first attempt to resolve any disagreement through good-faith discussion. If unresolved, the parties may use mediation or conciliation before resorting to litigation, subject to the final executed agreement.',
        'phpBank' => [
            'bank' => 'Bank of the Philippine Islands (BPI)',
            'accountName' => 'Competent Maritime Professionals and Sea Staff (COMPASS) Training Center Inc.',
            'accountNumber' => '003833-0215-31',
            'bankAddress' => 'Suite C Dona Felisa Syjuco Bldg., corner Remedios St., Taft Ave., Malate, Manila',
            'swift' => 'BOPIPHMM',
        ],
        'usdBank' => [
            'bank' => 'Bank of the Philippine Islands (BPI)',
            'accountName' => 'Competent Maritime Professionals and Sea Staff (COMPASS) Training Center Inc.',
            'accountNumber' => '003834-0094-62',
            'bankAddress' => 'Suite C Dona Felisa Syjuco Bldg., corner Remedios St., Taft Ave., Malate, Manila',
            'swift' => 'BOPIPHMM',
        ],
        'paymentAdviceEmails' => 'sales@compass.ph; billing@compass.ph',
        'compassSignatoryName' => 'MR. DAKILA P. VILLANUEVA',
        'compassSignatoryTitle' => 'President',
        'witnesses' => [
            ['name' => 'MS. ANALYN IGLESIA', 'title' => 'Sales and Marketing Manager', 'organization' => 'COMPASS Training Center Inc.'],
            ['name' => '', 'title' => 'Business Unit Team Lead', 'organization' => 'COMPASS Training Center Inc.'],
            ['name' => '', 'title' => 'Account Executive', 'organization' => 'COMPASS Training Center Inc.'],
        ],
    ];

    if ($type === 'facility') {
        return array_replace($common, [
            'templateRevision' => 'COMPASS-SA-2026',
            'versionDescription' => 'Facility Rental Service Agreement',
            'scope' => 'This Service Agreement is prepared to assist and address the Client’s facility, accommodation, logistics, practical-training, and related program requirements at the approved COMPASS site or facility.',
            'generalConditions' => "The confirmed program or itinerary shall be attached as an annex and shall form part of the final agreement. Facility use is subject to availability, approved capacity, site rules, activity risk controls, operating hours, and the specific inclusions stated in the commercial package.\n\nOnly the Client’s requested participant or user slots are billed when the approved rate is per person. Unused facility or batch capacity may be offered to other clients. PHP and USD charges shall be billed separately.",
            'compassResponsibilities' => 'COMPASS shall provide the confirmed facility areas, rooms, equipment, instructors or support personnel, accommodation, meals, transportation, insurance, security, and other inclusions expressly listed in the approved package. COMPASS shall conduct reasonable facility inspections and apply site safety, sanitation, and security procedures.',
            'clientResponsibilities' => 'The Client shall provide the approved program materials, instructors or facilitators when identified as a Client responsibility, complete participant information, required protective clothing and personal items, final schedules, activity plans, and authorized representatives. The Client and its participants shall be responsible for verified damage arising from misuse or non-compliance with facility rules.',
            'limitedLiability' => 'COMPASS shall not be liable for loss, injury, damage, or expense arising from activities outside the approved program or from a participant’s pre-existing condition, negligent act, rule violation, or unauthorized activity, except to the extent caused by COMPASS gross negligence or willful misconduct. The maximum liability shall be subject to applicable law and the insurance coverage obtained for the confirmed activity.',
        ]);
    }

    return $common;
}

function proposal_standard_inclusions(string $type, string $unit): array
{
    if ($type === 'facility') {
        return [
            'Use of the confirmed COMPASS facility areas, rooms, and equipment',
            'Site orientation, safety briefing, and facility coordination',
            'Applicable COMPASS support personnel stated in the approved package',
            'Facility inspection before and after use',
            'Other accommodation, meals, transportation, insurance, and logistical services expressly selected by the Client',
        ];
    }
    if (str_contains(strtolower($unit), 'people')) {
        return [
            'Qualified COMPASS PeopleSkills facilitator',
            'Workshop or program learning materials, when applicable',
            'Use of the confirmed training room and presentation facilities',
            'Facilitated exercises, activities, and participant feedback',
            'Certificate of Participation or Completion, subject to the confirmed program requirements',
        ];
    }
    return [
        'Qualified COMPASS instructor, facilitator, and/or assessor, as applicable',
        'Use of the applicable lecture room, workshop, simulator, equipment, and practical-training facility',
        'Course materials or handouts, when applicable',
        'Required practical exercises and assessments, when applicable',
        'Certificate of Completion or applicable training certificate, subject to attendance, assessment, and documentary requirements',
    ];
}

function proposal_official_residential_inclusions(): string
{
    return implode("\n", [
        'Travel or personal accident insurance',
        'Roundtrip transportation service between the agreed Client pick-up point and the COMPASS site',
        'Full-board meals for participants, including breakfast, lunch, dinner, and AM/PM snacks',
        'Accommodation',
        'Use of the applicable lecture room, clusters, workshop, simulator, equipment, and practical-training facility',
        'Certificate of Completion or applicable training certificate, subject to attendance, assessment, and documentary requirements',
    ]);
}
