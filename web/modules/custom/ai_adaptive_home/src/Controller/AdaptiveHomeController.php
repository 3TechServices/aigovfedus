<?php

namespace Drupal\ai_adaptive_home\Controller;

use Drupal\ai_adaptive_home\Service\AdaptiveHomePlanner;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Controller for the AI-Adaptive Hybrid Homepage.
 */
class AdaptiveHomeController extends ControllerBase {

  protected AdaptiveHomePlanner $planner;
  protected RequestStack $requestStack;

  public function __construct(AdaptiveHomePlanner $planner, RequestStack $request_stack) {
    $this->planner = $planner;
    $this->requestStack = $request_stack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ai_adaptive_home.planner'),
      $container->get('request_stack'),
    );
  }

  /**
   * Renders either the default homepage or the AI-adapted homepage for ?q=.
   */
  public function build(): array {
    $request = $this->requestStack->getCurrentRequest();
    $query = trim((string) ($request ? $request->query->get('q', '') : ''));

    $is_adaptive = ($query !== '');
    if ($is_adaptive) {
      $plan = $this->planner->planForQuery($query);
      $ai_summary = $plan['ai_summary'];
      $sections = $plan['sections'];
    }
    else {
      $ai_summary = '';
      $sections = $this->planner->getDefaultSections();
    }

    return [
      '#theme' => 'ai_adaptive_home_page',
      '#query' => $query,
      '#is_adaptive' => $is_adaptive,
      '#ai_summary' => $ai_summary,
      '#sections' => $sections,
      '#example_queries' => [
        'I want to know my region and region office information',
        'I need housing assistance in the Southwest',
        'How do I apply for Tribal enrollment or CDIB?',
        'Land and trust services in Great Plains',
      ],
      '#reset_url' => Url::fromRoute('<front>')->toString(),
      '#api_url' => Url::fromRoute('ai_adaptive_home.api')->toString(),
      '#attached' => [
        'library' => ['ai_adaptive_home/adaptive_home'],
      ],
      '#cache' => [
        'contexts' => ['url.query_args:q'],
        'tags' => ['node_list'],
      ],
    ];
  }

  /**
   * Returns adaptive homepage sections as JSON for no-reload transitions.
   */
  public function api(Request $request): JsonResponse {
    $query = trim((string) $request->query->get('q', ''));
    $is_adaptive = ($query !== '');

    if ($is_adaptive) {
      $plan = $this->planner->planForQuery($query);
      $ai_summary = $plan['ai_summary'];
      $sections = $plan['sections'];
    }
    else {
      $ai_summary = '';
      $sections = $this->planner->getDefaultSections();
    }

    return new JsonResponse([
      'query' => $query,
      'is_adaptive' => $is_adaptive,
      'ai_summary' => $ai_summary,
      'sections' => $sections,
    ]);
  }

}
