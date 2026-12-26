<?php

declare(strict_types=1);

namespace Drupal\Tests\gemini_provider\Unit\Plugin\AiProvider;

use Drupal\ai\Exception\AiResponseErrorException;
use Drupal\ai\OperationType\GenericType\AudioFile;
use Drupal\ai\OperationType\SpeechToText\SpeechToTextInput;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider;
use Gemini\Data\Blob;
use Gemini\Enums\MimeType;
use Gemini\Resources\GenerativeModel;
use Gemini\Responses\GenerativeModel\GenerateContentResponse;
use Gemini\Testing\ClientFake;
use PHPUnit\Framework\TestCase;

/**
 * Tests the MIME type GeminiProvider::speechToText() sends for audio.
 *
 * Blob::from() throws a \ValueError for MIME types missing from the Gemini
 * client's MimeType enum. Drupal assigns some of those itself, such as
 * audio/x-wav for .wav files, so they are mapped before the Blob is built.
 *
 * @coversDefaultClass \Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider
 * @group gemini_provider
 */
class GeminiProviderSpeechToTextTest extends TestCase {

  /**
   * The provider instance created without constructor.
   *
   * @var \Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider
   */
  protected GeminiProvider $provider;

  /**
   * The fake Gemini client.
   *
   * @var \Gemini\Testing\ClientFake
   */
  protected ClientFake $client;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $reflection = new \ReflectionClass(GeminiProvider::class);
    $this->provider = $reflection->newInstanceWithoutConstructor();

    $this->client = new ClientFake([GenerateContentResponse::fake()]);
    (new \ReflectionProperty(GeminiProvider::class, 'client'))->setValue($this->provider, $this->client);

    // speechToText() reads the safety settings from the provider config.
    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->method('get')->willReturn($this->createMock(ImmutableConfig::class));
    (new \ReflectionProperty(GeminiProvider::class, 'configFactory'))->setValue($this->provider, $config_factory);
  }

  /**
   * Provides audio MIME types and the type they are sent to Gemini as.
   *
   * @return array
   *   Test cases: the MIME type of the file, and the type sent to Gemini.
   */
  public static function audioMimeTypeProvider(): array {
    return [
      'WAV, as Drupal assigns it' => ['audio/x-wav', MimeType::AUDIO_WAV],
      'AIFF, as Drupal assigns it' => ['audio/x-aiff', MimeType::AUDIO_AIFF],
      'MP3, as Drupal assigns it' => ['audio/mpeg', MimeType::AUDIO_MP3],
      'a type the client already knows' => ['audio/ogg', MimeType::AUDIO_OGG],
    ];
  }

  /**
   * Tests audio is sent with a MIME type the Gemini client knows.
   *
   * @covers ::speechToText
   * @dataProvider audioMimeTypeProvider
   */
  public function testAudioMimeTypeIsMapped(string $mime_type, MimeType $expected): void {
    $input = new SpeechToTextInput(new AudioFile('fake-audio-binary', $mime_type, 'test'));

    $this->provider->speechToText($input, 'gemini-3.8-flash');

    $this->client->assertSent(
      GenerativeModel::class,
      'gemini-3.8-flash',
      fn(string $method, array $args): bool =>
        $method === 'generateContent' && $args[0][1] instanceof Blob && $args[0][1]->mimeType === $expected,
    );
  }

  /**
   * Tests an audio type the Gemini client cannot send fails before a request.
   *
   * Drupal assigns audio/mp4 to .m4a files. The Gemini API supports M4A, but
   * the Gemini client's MimeType enum has no case for it.
   *
   * @covers ::speechToText
   */
  public function testUnsupportedAudioTypeThrowsBeforeRequest(): void {
    $input = new SpeechToTextInput(new AudioFile('fake-audio-binary', 'audio/mp4', 'test.m4a'));

    try {
      $this->provider->speechToText($input, 'gemini-3.8-flash');
      $this->fail('Expected an AiResponseErrorException.');
    }
    catch (AiResponseErrorException $e) {
      $this->assertStringContainsString('audio/mp4', $e->getMessage());
    }
    $this->client->assertNothingSent();
  }

}
