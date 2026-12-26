<?php

declare(strict_types=1);

namespace Drupal\Tests\gemini_provider\Unit\Plugin\AiProvider;

use Drupal\ai\Exception\AiResponseErrorException;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInput;
use Drupal\ai\OperationType\Embeddings\EmbeddingsOutput;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider;
use Gemini\Data\Content;
use Gemini\Enums\MimeType;
use Gemini\Resources\EmbeddingModel;
use Gemini\Responses\GenerativeModel\EmbedContentResponse;
use Gemini\Testing\ClientFake;
use PHPUnit\Framework\TestCase;

/**
 * Tests GeminiProvider::embeddings() builds the correct Gemini content type.
 *
 * The embeddings() method routes to one of three Gemini content shapes
 * depending on the input:
 *
 *   string           → plain text, passed as-is
 *   image only       → Blob (base64 + MIME type)
 *   text + image     → Content with two parts
 *
 * Sending the wrong shape silently produces wrong vectors with no API error,
 * which is why these tests assert the exact argument type received by the SDK.
 *
 * @coversDefaultClass \Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider
 * @group gemini_provider
 */
class GeminiProviderEmbeddingsTest extends TestCase {

  /**
   * The provider instance created without constructor.
   *
   * @var \Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider
   */
  protected GeminiProvider $provider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $reflection = new \ReflectionClass(GeminiProvider::class);
    $this->provider = $reflection->newInstanceWithoutConstructor();
  }

  /**
   * Injects a ClientFake with pre-seeded EmbedContentResponse(s).
   *
   * GeminiProvider::$client is untyped, so any object implementing
   * ClientContract (including ClientFake) can be substituted via reflection.
   *
   * @param int $times
   *   Number of fake responses to seed (one per embeddings() call).
   *
   * @return \Gemini\Testing\ClientFake
   *   The fake client, used for assertSent() checks after the call.
   */
  private function seedClient(int $times = 1): ClientFake {
    $responses = array_fill(0, $times, EmbedContentResponse::fake());
    $clientFake = new ClientFake($responses);

    $property = new \ReflectionProperty(GeminiProvider::class, 'client');
    $property->setValue($this->provider, $clientFake);

    return $clientFake;
  }

  /**
   * Creates a minimal ImageFile with fake binary data for testing.
   */
  private function makeImage(): ImageFile {
    return new ImageFile('fake-png-binary', 'image/png', 'test.png');
  }

  // ---------------------------------------------------------------------------
  // gemini-embedding-001
  // ---------------------------------------------------------------------------

  /**
   * Tests text + image with gemini-embedding-001 throws before the API call.
   *
   * The gemini-embedding-001 model does not support image embeddings at all —
   * neither image-only nor text+image. The method must raise
   * AiResponseErrorException without making any API call.
   *
   * @covers ::embeddings
   */
  public function testEmbeddingModel001TextAndImageThrowsException(): void {
    $model = 'models/gemini-embedding-001';

    $input = new EmbeddingsInput('describe this image', $this->makeImage());

    $this->expectException(AiResponseErrorException::class);
    $this->provider->embeddings($input, $model);
  }

  /**
   * Tests text-only with gemini-embedding-001 sends a plain string.
   *
   * Without an image, the multimodal code path must NOT run — embedContent()
   * should receive a raw string so no unnecessary Content wrapper is created.
   *
   * @covers ::embeddings
   */
  public function testEmbeddingModel001TextOnlySendsString(): void {
    $clientFake = $this->seedClient();
    $model = 'models/gemini-embedding-001';

    $input = new EmbeddingsInput('text-only prompt');
    $output = $this->provider->embeddings($input, $model);

    $this->assertInstanceOf(EmbeddingsOutput::class, $output);
    $clientFake->assertSent(
      EmbeddingModel::class,
      $model,
      fn(string $method, array $args): bool =>
        $method === 'embedContent' && is_string($args[0]),
    );
  }

  // ---------------------------------------------------------------------------
  // gemini-embedding-2: text, image, and text + image are all supported
  // ---------------------------------------------------------------------------

  /**
   * Tests gemini-embedding-2 text-only embedding sends a plain string.
   *
   * @covers ::embeddings
   */
  public function testGeminiEmbedding2TextOnlySendsString(): void {
    $clientFake = $this->seedClient();
    $model = 'gemini-embedding-2';

    $input = new EmbeddingsInput('text-only prompt');
    $output = $this->provider->embeddings($input, $model);

    $this->assertInstanceOf(EmbeddingsOutput::class, $output);
    $clientFake->assertSent(
      EmbeddingModel::class,
      $model,
      fn(string $method, array $args): bool =>
        $method === 'embedContent' && is_string($args[0]),
    );
  }

  /**
   * Tests gemini-embedding-2 image-only embedding sends a single-part Content.
   *
   * When no text is provided but an image is set, embedContent() receives a
   * Content object containing a single Blob part. gemini-embedding-2 supports
   * this; gemini-embedding-001 does not.
   *
   * @covers ::embeddings
   */
  public function testGeminiEmbedding2ImageOnlySendsContent(): void {
    $clientFake = $this->seedClient();
    $model = 'gemini-embedding-2';

    $input = new EmbeddingsInput('', $this->makeImage());
    $output = $this->provider->embeddings($input, $model);

    $this->assertInstanceOf(EmbeddingsOutput::class, $output);
    $clientFake->assertSent(
      EmbeddingModel::class,
      $model,
      fn(string $method, array $args): bool =>
        $method === 'embedContent' && $args[0] instanceof Content,
    );
  }

  /**
   * Tests gemini-embedding-001 image-only throws before reaching the API.
   *
   * The gemini-embedding-001 model cannot embed an image without an
   * accompanying text prompt. The method must raise AiResponseErrorException
   * without making any API call.
   *
   * @covers ::embeddings
   */
  public function testEmbeddingModel001ImageOnlyThrowsException(): void {
    $model = 'models/gemini-embedding-001';

    $input = new EmbeddingsInput('', $this->makeImage());

    $this->expectException(AiResponseErrorException::class);
    $this->provider->embeddings($input, $model);
  }

  /**
   * Tests gemini-embedding-2 text + image sends a multipart Content.
   *
   * @covers ::embeddings
   */
  public function testGeminiEmbedding2TextAndImageSendsContent(): void {
    $clientFake = $this->seedClient();
    $model = 'gemini-embedding-2';

    $input = new EmbeddingsInput('describe this image', $this->makeImage());
    $output = $this->provider->embeddings($input, $model);

    $this->assertInstanceOf(EmbeddingsOutput::class, $output);
    $clientFake->assertSent(
      EmbeddingModel::class,
      $model,
      fn(string $method, array $args): bool =>
        $method === 'embedContent' && $args[0] instanceof Content,
    );
  }

  // ---------------------------------------------------------------------------
  // Output correctness
  // ---------------------------------------------------------------------------

  /**
   * Tests that embedding float values from the API response are returned.
   *
   * Verifies the provider correctly unwraps the SDK response and passes the
   * embedding vector through to EmbeddingsOutput::getNormalized().
   *
   * @covers ::embeddings
   */
  public function testEmbeddingsOutputContainsFloatValues(): void {
    $this->seedClient();

    $output = $this->provider->embeddings('hello world', 'gemini-embedding-2');

    $normalized = $output->getNormalized();
    $this->assertNotEmpty($normalized);
    $this->assertIsFloat($normalized[0]);
  }

  /**
   * Tests an image type the Gemini client cannot send fails before a request.
   *
   * Blob::from() would throw a \ValueError for image/gif, which escapes
   * catch (\Exception) blocks. Core's image field allows GIF by default.
   *
   * @covers ::embeddings
   */
  public function testUnsupportedImageTypeThrowsBeforeRequest(): void {
    $clientFake = $this->seedClient();
    $input = new EmbeddingsInput('', new ImageFile('fake-gif-binary', 'image/gif', 'test.gif'));

    try {
      $this->provider->embeddings($input, 'gemini-embedding-2');
      $this->fail('Expected an AiResponseErrorException.');
    }
    catch (AiResponseErrorException $e) {
      $this->assertStringContainsString('image/gif', $e->getMessage());
    }
    $clientFake->assertNothingSent();
  }

  /**
   * Tests that the image/jpg alias is sent as image/jpeg.
   *
   * @covers ::embeddings
   */
  public function testImageJpgIsSentAsJpeg(): void {
    $clientFake = $this->seedClient();
    $input = new EmbeddingsInput('', new ImageFile('fake-jpeg-binary', 'image/jpg', 'test.jpg'));

    $this->provider->embeddings($input, 'gemini-embedding-2');

    $clientFake->assertSent(
      EmbeddingModel::class,
      'gemini-embedding-2',
      fn(string $method, array $args): bool =>
        $args[0] instanceof Content && $args[0]->parts[0]->inlineData->mimeType === MimeType::IMAGE_JPEG,
    );
  }

}
