<?php

/**
 * @file
 * Idempotent Drush script to seed BIA-style POC nodes.
 *
 * Run with:
 *   ./vendor/bin/drush scr web/modules/custom/ai_adaptive_home/scripts/seed_sample_content.php
 */

use Drupal\node\Entity\Node;

$create_node_if_missing = function (string $type, string $title, array $fields) {
  $existing = \Drupal::entityTypeManager()
    ->getStorage('node')
    ->loadByProperties(['type' => $type, 'title' => $title]);
  if (!empty($existing)) {
    return reset($existing);
  }
  $node = Node::create(array_merge([
    'type' => $type,
    'title' => $title,
    'status' => 1,
    'uid' => 1,
  ], $fields));
  $node->save();
  return $node;
};

// 1. Seed Regional Offices.
$regions = [];
$regions['southwest'] = $create_node_if_missing('regional_office', 'Southwest Regional Office', [
  'body' => ['value' => '<p>Serves 27 federally recognized tribes across New Mexico, Colorado, and parts of Texas through 10 agencies, providing Indian Services and Trust Services.</p>', 'format' => 'basic_html'],
  'field_director' => 'Patricia Matlock (Acting Regional Director)',
  'field_phone' => '(505) 563-3100',
  'field_address' => "1001 Indian School Road NW\nAlbuquerque, NM 87104",
  'field_states_covered' => 'New Mexico, Colorado, Texas',
]);

$regions['alaska'] = $create_node_if_missing('regional_office', 'Alaska Regional Office', [
  'body' => ['value' => '<p>Provides programs and trust services to 229 federally recognized tribes and Alaska Native villages across the state of Alaska.</p>', 'format' => 'basic_html'],
  'field_director' => 'Jolene John (Regional Director)',
  'field_phone' => '(907) 271-4000',
  'field_address' => "3601 C Street, Suite 1200\nAnchorage, AK 99503",
  'field_states_covered' => 'Alaska',
]);

$regions['navajo'] = $create_node_if_missing('regional_office', 'Navajo Regional Office', [
  'body' => ['value' => '<p>Supports the Navajo Nation across Arizona, New Mexico, and Utah with land management, transportation, social services, and self-determination contracts.</p>', 'format' => 'basic_html'],
  'field_director' => 'Gregory Mehojah (Regional Director)',
  'field_phone' => '(505) 863-8314',
  'field_address' => "301 West Hill Street\nGallup, NM 87301",
  'field_states_covered' => 'Arizona, New Mexico, Utah (Navajo Nation)',
]);

$regions['great_plains'] = $create_node_if_missing('regional_office', 'Great Plains Regional Office', [
  'body' => ['value' => '<p>Serves 16 federally recognized tribes across North Dakota, South Dakota, and Nebraska, supporting agriculture, trust land, and human services.</p>', 'format' => 'basic_html'],
  'field_director' => 'Tim LaPointe (Regional Director)',
  'field_phone' => '(605) 226-7343',
  'field_address' => "115 4th Avenue SE, Suite 400\nAberdeen, SD 57401",
  'field_states_covered' => 'North Dakota, South Dakota, Nebraska',
]);

$regions['eastern'] = $create_node_if_missing('regional_office', 'Eastern Regional Office', [
  'body' => ['value' => '<p>Serves federally recognized tribes along the East Coast and Gulf Coast, from Maine to Florida and Louisiana.</p>', 'format' => 'basic_html'],
  'field_director' => 'Kimberly Bouchard (Regional Director)',
  'field_phone' => '(615) 564-6500',
  'field_address' => "545 Marriott Drive, Suite 700\nNashville, TN 37214",
  'field_states_covered' => 'Maine, New York, North Carolina, Florida, Louisiana, Connecticut, Massachusetts, Mississippi, South Carolina, Virginia',
]);

// 2. Seed Programs & Services.
$create_node_if_missing('program_service', 'Housing Improvement Program (HIP)', [
  'body' => ['value' => '<p>Provides grants for repairing, renovating, or replacing existing substandard housing, or building modest new homes for eligible American Indian and Alaska Native families. Contact your local agency or regional office to apply.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Indian Services',
  'field_related_region' => [
    ['target_id' => $regions['southwest']->id()],
    ['target_id' => $regions['navajo']->id()],
    ['target_id' => $regions['alaska']->id()],
  ],
]);

$create_node_if_missing('program_service', 'Tribal Enrollment & CDIB Services', [
  'body' => ['value' => '<p>Assists individuals with Certificate of Degree of Indian Blood (CDIB) requests, tribal membership verification, and connects users with tribal enrollment offices.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Indian Services',
  'field_related_region' => [
    ['target_id' => $regions['southwest']->id()],
    ['target_id' => $regions['great_plains']->id()],
    ['target_id' => $regions['eastern']->id()],
  ],
]);

$create_node_if_missing('program_service', 'Land & Trust Services (Fee-to-Trust)', [
  'body' => ['value' => '<p>Manages land acquisitions into trust status, probate, real estate leasing, rights-of-way, and Land Titles and Records Office (LTRO) services.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Trust Services',
  'field_related_region' => [
    ['target_id' => $regions['southwest']->id()],
    ['target_id' => $regions['great_plains']->id()],
    ['target_id' => $regions['eastern']->id()],
  ],
]);

$create_node_if_missing('program_service', 'General & Burial Financial Assistance', [
  'body' => ['value' => '<p>Provides financial assistance for essential needs, emergency disaster relief, child welfare (ICWA), and burial assistance for eligible individuals through tribal and BIA social services.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Indian Services',
  'field_related_region' => [
    ['target_id' => $regions['alaska']->id()],
    ['target_id' => $regions['navajo']->id()],
    ['target_id' => $regions['great_plains']->id()],
  ],
]);

$create_node_if_missing('program_service', 'Forestry & Natural Resources Management', [
  'body' => ['value' => '<p>Supports sustainable forestry, wildfire management, water resources, wildlife conservation, and irrigation projects on trust lands.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Trust Services',
  'field_related_region' => [
    ['target_id' => $regions['southwest']->id()],
    ['target_id' => $regions['alaska']->id()],
  ],
]);

$create_node_if_missing('program_service', 'Tribal Justice & Law Enforcement Support', [
  'body' => ['value' => '<p>Provides funding, technical assistance, and direct law enforcement, tribal court support, and emergency management services across Indian Country.</p>', 'format' => 'basic_html'],
  'field_office_category' => 'Office of Justice Services',
  'field_related_region' => [
    ['target_id' => $regions['great_plains']->id()],
    ['target_id' => $regions['navajo']->id()],
  ],
]);

// 3. Seed Resources & Forms.
$create_node_if_missing('resource_form', 'Housing Improvement Program Application (BIA-6407)', [
  'body' => ['value' => '<p>Official application form for the BIA Housing Improvement Program (HIP). Submit to your local tribal housing office or BIA Regional Office.</p>', 'format' => 'basic_html'],
  'field_resource_category' => 'Housing',
  'field_external_url' => 'https://www.bia.gov/sites/default/files/dup/assets/public/raca/online_forms/pdf/1076-0084_HIP_Application_508.pdf',
]);

$create_node_if_missing('resource_form', 'Certificate of Degree of Indian Blood (CDIB) Form', [
  'body' => ['value' => '<p>Request form for a Certificate of Degree of Indian Blood (CDIB) issued by the Bureau of Indian Affairs.</p>', 'format' => 'basic_html'],
  'field_resource_category' => 'Enrollment',
  'field_external_url' => 'https://www.bia.gov/service/tracing-american-indian-and-alaska-native-ancestry',
]);

$create_node_if_missing('resource_form', 'Tribal Leaders Directory', [
  'body' => ['value' => '<p>Official directory of federally recognized tribes, tribal leaders, and contact information organized by BIA region.</p>', 'format' => 'basic_html'],
  'field_resource_category' => 'Regional Directory',
  'field_external_url' => 'https://www.bia.gov/service/tribal-leaders-directory',
]);

$create_node_if_missing('resource_form', 'Regional Office Contact & Jurisdiction Guide', [
  'body' => ['value' => '<p>Lookup guide showing all 12 BIA Regional Offices, states covered, and agency phone numbers.</p>', 'format' => 'basic_html'],
  'field_resource_category' => 'Regional Directory',
  'field_external_url' => 'https://www.bia.gov/regional-offices',
]);

echo "Sample content seeded.\n";
