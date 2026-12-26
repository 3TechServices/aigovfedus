<?php

namespace Drupal\ai_adaptive_home\Service;

use Drupal\ai\AiProviderPluginManager;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\node\NodeInterface;

/**
 * Plans and assembles adaptive homepage sections using Drupal AI (Gemini).
 */
class AdaptiveHomePlanner {

  protected EntityTypeManagerInterface $entityTypeManager;
  protected AiProviderPluginManager $providerManager;
  protected LoggerChannelFactoryInterface $loggerFactory;

  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    AiProviderPluginManager $provider_manager,
    LoggerChannelFactoryInterface $logger_factory,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->providerManager = $provider_manager;
    $this->loggerFactory = $logger_factory;
  }

  /**
   * Returns default overview sections when no search query is active.
   */
  public function getDefaultSections(): array {
    $regions = $this->loadNodesByType('regional_office', 5);
    $services = $this->loadNodesByType('program_service', 6);
    $resources = $this->loadNodesByType('resource_form', 4);

    $sections = [];
    if ($regions) {
      $sections[] = [
        'heading' => 'Regional Offices',
        'subtitle' => 'Locate BIA regional offices, directors, and contact information.',
        'items' => array_map([$this, 'serializeNodeForView'], $regions),
      ];
    }
    if ($services) {
      $sections[] = [
        'heading' => 'Programs & Services',
        'subtitle' => 'Explore Indian Services, Trust Services, and Justice Services.',
        'items' => array_map([$this, 'serializeNodeForView'], $services),
      ];
    }
    if ($resources) {
      $sections[] = [
        'heading' => 'Forms & Resources',
        'subtitle' => 'Direct links to applications, directories, and guides.',
        'items' => array_map([$this, 'serializeNodeForView'], $resources),
      ];
    }

    return $sections;
  }

  /**
   * Uses the default AI chat provider to assemble relevant homepage sections.
   */
  public function planForQuery(string $query): array {
    $catalog = $this->buildCatalog();
    if (empty($catalog)) {
      return [
        'ai_summary' => 'No content is currently available to match your request.',
        'sections' => [],
      ];
    }

    try {
      $default = $this->providerManager->getDefaultProviderForOperationType('chat');
      if (empty($default['provider_id']) || empty($default['model_id'])) {
        throw new \RuntimeException('No default chat AI provider is configured.');
      }

      $provider = $this->providerManager->createInstance($default['provider_id']);
      $system_prompt = <<<PROMPT
You are the Indian Affairs (BIA.gov-style) Adaptive Homepage Planner.
A user entered a search or question on the homepage. Your job is to select all relevant Drupal content items from the catalog below and organize them into clear, helpful homepage sections so the user sees everything they need on one page at once.

Return ONLY valid JSON (no markdown code fences, no extra commentary) with this exact structure:
{
  "ai_summary": "A concise, helpful 2-3 sentence answer directly addressing the user's question based on the catalog.",
  "sections": [
    {
      "heading": "Section Heading",
      "subtitle": "Short explanation of why these items are shown.",
      "node_ids": [1, 2]
    }
  ]
}

Rules:
- Only use node_ids that exist in the provided catalog.
- Put the most directly relevant section first (e.g., Regional Offices first when the user asks about regions or offices; Programs/Services first when they ask about assistance; include related Forms/Resources in a following section when helpful).
- Do not return empty sections.
PROMPT;

      $user_prompt = "User query: \"{$query}\"\n\nAvailable content catalog (JSON):\n" . json_encode($catalog, JSON_UNESCAPED_SLASHES);

      $input = new ChatInput([new ChatMessage('user', $user_prompt)]);
      $input->setSystemPrompt($system_prompt);

      $response = $provider->chat($input, $default['model_id'], ['ai_adaptive_home']);
      $raw_text = trim($response->getNormalized()->getText());

      // Strip markdown code fences if the model wrapped the JSON.
      $clean_json = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $raw_text);
      $decoded = json_decode((string) $clean_json, TRUE);

      if (!is_array($decoded) || empty($decoded['sections'])) {
        throw new \RuntimeException('AI returned invalid or empty JSON: ' . $raw_text);
      }

      $sections = $this->hydrateSections($decoded['sections']);
      if (empty($sections)) {
        return $this->keywordFallback($query);
      }

      return [
        'ai_summary' => (string) ($decoded['ai_summary'] ?? ''),
        'sections' => $sections,
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('ai_adaptive_home')->warning('AI planning failed, using fallback: @msg', [
        '@msg' => $e->getMessage(),
      ]);
      return $this->keywordFallback($query);
    }
  }

  /**
   * Hydrates AI-selected node IDs into renderable section arrays.
   */
  protected function hydrateSections(array $raw_sections): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $sections = [];

    foreach ($raw_sections as $section) {
      $nids = array_values(array_unique(array_filter(array_map('intval', $section['node_ids'] ?? []))));
      if (empty($nids)) {
        continue;
      }

      $nodes = $storage->loadMultiple($nids);
      $items = [];
      foreach ($nids as $nid) {
        if (isset($nodes[$nid]) && $nodes[$nid] instanceof NodeInterface && $nodes[$nid]->isPublished()) {
          $items[] = $this->serializeNodeForView($nodes[$nid]);
        }
      }

      if (!empty($items)) {
        $sections[] = [
          'heading' => (string) ($section['heading'] ?? 'Related Information'),
          'subtitle' => (string) ($section['subtitle'] ?? ''),
          'items' => $items,
        ];
      }
    }

    return $sections;
  }

  /**
   * Builds a compact catalog of all published BIA content for the AI prompt.
   */
  protected function buildCatalog(): array {
    $types = ['regional_office', 'program_service', 'resource_form'];
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->condition('type', $types, 'IN')
      ->execute();

    if (empty($nids)) {
      return [];
    }

    $catalog = [];
    foreach ($storage->loadMultiple($nids) as $node) {
      /** @var \Drupal\node\NodeInterface $node */
      $entry = [
        'nid' => (int) $node->id(),
        'type' => $node->bundle(),
        'title' => $node->label(),
        'summary' => $node->hasField('body') && !$node->get('body')->isEmpty()
          ? trim(strip_tags((string) $node->get('body')->value))
          : '',
      ];
      if ($node->hasField('field_states_covered') && !$node->get('field_states_covered')->isEmpty()) {
        $entry['states_covered'] = $node->get('field_states_covered')->value;
      }
      if ($node->hasField('field_office_category') && !$node->get('field_office_category')->isEmpty()) {
        $entry['office_category'] = $node->get('field_office_category')->value;
      }
      if ($node->hasField('field_resource_category') && !$node->get('field_resource_category')->isEmpty()) {
        $entry['resource_category'] = $node->get('field_resource_category')->value;
      }
      $catalog[] = $entry;
    }

    return $catalog;
  }

  /**
   * Fallback keyword matching if AI is unavailable.
   */
  protected function keywordFallback(string $query): array {
    $terms = array_filter(preg_split('/\s+/', strtolower(trim($query))));
    $types = [
      'regional_office' => 'Matching Regional Offices',
      'program_service' => 'Matching Programs & Services',
      'resource_form' => 'Matching Forms & Resources',
    ];

    $sections = [];
    foreach ($types as $bundle => $heading) {
      $matched = [];
      foreach ($this->loadNodesByType($bundle, 20) as $node) {
        $haystack = strtolower($node->label() . ' ' . ($node->hasField('body') ? strip_tags((string) $node->get('body')->value) : ''));
        if ($node->hasField('field_states_covered')) {
          $haystack .= ' ' . strtolower((string) $node->get('field_states_covered')->value);
        }
        foreach ($terms as $term) {
          if (strlen($term) > 2 && str_contains($haystack, $term)) {
            $matched[] = $this->serializeNodeForView($node);
            break;
          }
        }
      }
      if (!empty($matched)) {
        $sections[] = [
          'heading' => $heading,
          'subtitle' => 'Matched by keyword search.',
          'items' => $matched,
        ];
      }
    }

    return [
      'ai_summary' => 'Showing content matching your search.',
      'sections' => $sections,
    ];
  }

  /**
   * Loads published nodes of a given bundle.
   */
  protected function loadNodesByType(string $bundle, int $limit): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $nids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 1)
      ->condition('type', $bundle)
      ->sort('title', 'ASC')
      ->range(0, $limit)
      ->execute();

    return $nids ? $storage->loadMultiple($nids) : [];
  }

  /**
   * Serializes a node into a clean array for the Twig template.
   */
  protected function serializeNodeForView(NodeInterface $node): array {
    $type_labels = [
      'regional_office' => 'Regional Office',
      'program_service' => 'Program / Service',
      'resource_form' => 'Resource / Form',
    ];

    $meta = [];
    if ($node->hasField('field_director') && !$node->get('field_director')->isEmpty()) {
      $meta[] = ['label' => 'Director', 'value' => $node->get('field_director')->value];
    }
    if ($node->hasField('field_phone') && !$node->get('field_phone')->isEmpty()) {
      $meta[] = ['label' => 'Phone', 'value' => $node->get('field_phone')->value];
    }
    if ($node->hasField('field_states_covered') && !$node->get('field_states_covered')->isEmpty()) {
      $meta[] = ['label' => 'Jurisdiction', 'value' => $node->get('field_states_covered')->value];
    }
    if ($node->hasField('field_address') && !$node->get('field_address')->isEmpty()) {
      $meta[] = ['label' => 'Address', 'value' => $node->get('field_address')->value];
    }
    if ($node->hasField('field_office_category') && !$node->get('field_office_category')->isEmpty()) {
      $meta[] = ['label' => 'Office', 'value' => $node->get('field_office_category')->value];
    }
    if ($node->hasField('field_resource_category') && !$node->get('field_resource_category')->isEmpty()) {
      $meta[] = ['label' => 'Category', 'value' => $node->get('field_resource_category')->value];
    }

    return [
      'nid' => $node->id(),
      'type' => $node->bundle(),
      'type_label' => $type_labels[$node->bundle()] ?? $node->bundle(),
      'title' => $node->label(),
      'url' => $node->toUrl()->toString(),
      'summary' => $node->hasField('body') && !$node->get('body')->isEmpty()
        ? trim(strip_tags((string) $node->get('body')->value))
        : '',
      'meta' => $meta,
      'external_url' => $node->hasField('field_external_url') && !$node->get('field_external_url')->isEmpty()
        ? $node->get('field_external_url')->value
        : '',
    ];
  }

}
