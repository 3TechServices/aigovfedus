<?php

declare(strict_types=1);

namespace Drupal\Tests\gemini_provider\Unit\Plugin\AiProvider;

use Drupal\ai\Exception\AiResponseErrorException;
use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\GenericType\DocumentFile;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider;
use Gemini\Data\Content;
use Gemini\Enums\MimeType;
use Gemini\Enums\Role;
use Gemini\Resources\GenerativeModel;
use Gemini\Responses\GenerativeModel\GenerateContentResponse;
use Gemini\Testing\ClientFake;
use PHPUnit\Framework\TestCase;

// cspell:ignore officedocument openxmlformats wordprocessingml

/**
 * Tests GeminiProvider chat-related pure logic.
 *
 * @coversDefaultClass \Drupal\gemini_provider\Plugin\AiProvider\GeminiProvider
 * @group gemini_provider
 */
class GeminiProviderChatTest extends TestCase {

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
   * Tests that setChatSystemRole() maps to the Gemini 'model' role.
   *
   * Gemini only supports 'model' and 'user' roles. System instructions
   * must use the 'model' role — using 'user' would silently break prompts.
   *
   * @covers ::setChatSystemRole
   */
  public function testSetChatSystemRoleUsesModelRole(): void {
    $this->provider->setChatSystemRole('You are a helpful assistant.');

    $property = new \ReflectionProperty(GeminiProvider::class, 'systemMessage');
    $system_message = $property->getValue($this->provider);

    $this->assertInstanceOf(Content::class, $system_message);
    $this->assertSame(Role::MODEL, $system_message->role);
  }

  /**
   * Tests that setChatSystemRole() with empty string leaves systemMessage NULL.
   *
   * @covers ::setChatSystemRole
   */
  public function testSetChatSystemRoleEmpty(): void {
    $this->provider->setChatSystemRole('');

    $property = new \ReflectionProperty(GeminiProvider::class, 'systemMessage');
    $this->assertNull($property->getValue($this->provider));
  }

  /**
   * Tests that setChatSystemRole() with NULL leaves systemMessage NULL.
   *
   * @covers ::setChatSystemRole
   */
  public function testSetChatSystemRoleNull(): void {
    $this->provider->setChatSystemRole(NULL);

    $property = new \ReflectionProperty(GeminiProvider::class, 'systemMessage');
    $this->assertNull($property->getValue($this->provider));
  }

  /**
   * Tests an image type the Gemini client cannot send fails before a request.
   *
   * Blob::from() would throw a \ValueError for image/gif, which escapes
   * catch (\Exception) blocks. Core's image field allows GIF by default.
   *
   * @covers ::chat
   */
  public function testUnsupportedImageTypeThrowsBeforeRequest(): void {
    $client = new ClientFake([]);
    (new \ReflectionProperty(GeminiProvider::class, 'client'))->setValue($this->provider, $client);
    $image = new ImageFile('fake-gif-binary', 'image/gif', 'test.gif');
    $input = new ChatInput([new ChatMessage('user', 'Describe this image.', [$image])]);

    try {
      $this->provider->chat($input, 'gemini-3.8-flash');
      $this->fail('Expected an AiResponseErrorException.');
    }
    catch (AiResponseErrorException $e) {
      $this->assertStringContainsString('image/gif', $e->getMessage());
    }
    $client->assertNothingSent();
  }

  /**
   * Tests a PDF attached to a chat message is sent to Gemini.
   *
   * The Chat Explorer attaches PDFs as a DocumentFile, which
   * ChatMessage::getImages() leaves out.
   *
   * @covers ::chat
   */
  public function testPdfAttachmentIsSent(): void {
    $client = $this->setFakeClient();
    $pdf = new DocumentFile('%PDF-1.7 fake-pdf-binary', 'application/pdf', 'invoice.pdf');
    $input = new ChatInput([new ChatMessage('user', 'Describe this PDF.', [$pdf])]);

    $this->provider->chat($input, 'gemini-3.8-flash');

    $contents = $this->getSentContents($client);
    $this->assertCount(1, $contents);
    $parts = $contents[0]->parts;
    $this->assertCount(2, $parts);
    $this->assertSame('Describe this PDF.', $parts[0]->text);
    $this->assertSame(MimeType::APPLICATION_PDF, $parts[1]->inlineData?->mimeType);
    $this->assertSame(base64_encode('%PDF-1.7 fake-pdf-binary'), $parts[1]->inlineData?->data);
  }

  /**
   * Tests an image attached to a chat message is still sent to Gemini.
   *
   * @covers ::chat
   */
  public function testImageAttachmentIsSent(): void {
    $client = $this->setFakeClient();
    $image = new ImageFile('fake-png-binary', 'image/png', 'photo.png');
    $input = new ChatInput([new ChatMessage('user', 'Describe this image.', [$image])]);

    $this->provider->chat($input, 'gemini-3.8-flash');

    $parts = $this->getSentContents($client)[0]->parts;
    $this->assertCount(2, $parts);
    $this->assertSame(MimeType::IMAGE_PNG, $parts[1]->inlineData?->mimeType);
    $this->assertSame(base64_encode('fake-png-binary'), $parts[1]->inlineData?->data);
  }

  /**
   * Tests a document type Gemini cannot read fails instead of being dropped.
   *
   * @covers ::chat
   */
  public function testUnsupportedDocumentTypeThrowsBeforeRequest(): void {
    $client = $this->setFakeClient();
    $mime_type = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    $document = new DocumentFile('fake-docx-binary', $mime_type, 'report.docx');
    $input = new ChatInput([new ChatMessage('user', 'Summarize this document.', [$document])]);

    try {
      $this->provider->chat($input, 'gemini-3.8-flash');
      $this->fail('Expected an AiResponseErrorException.');
    }
    catch (AiResponseErrorException $e) {
      $this->assertStringContainsString($mime_type, $e->getMessage());
    }
    $client->assertNothingSent();
  }

  /**
   * Tests a non-streamed chat response has the assistant role.
   *
   * @covers ::chat
   */
  public function testChatResponseHasAssistantRole(): void {
    $this->setFakeClient();
    $input = new ChatInput([new ChatMessage('user', 'Hello')]);

    $output = $this->provider->chat($input, 'gemini-3.8-flash');

    $this->assertSame('assistant', $output->getNormalized()->getRole());
  }

  /**
   * Sets a fake Gemini client and the configuration chat() reads.
   *
   * @return \Gemini\Testing\ClientFake
   *   The fake client, returning one generateContent response.
   */
  protected function setFakeClient(): ClientFake {
    $client = new ClientFake([GenerateContentResponse::fake()]);
    (new \ReflectionProperty(GeminiProvider::class, 'client'))->setValue($this->provider, $client);
    (new \ReflectionProperty(GeminiProvider::class, 'configuration'))->setValue($this->provider, []);

    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->method('get')->willReturn($this->createMock(ImmutableConfig::class));
    (new \ReflectionProperty(GeminiProvider::class, 'configFactory'))->setValue($this->provider, $config_factory);

    return $client;
  }

  /**
   * Gets the contents passed to the fake client's generateContent().
   *
   * @param \Gemini\Testing\ClientFake $client
   *   The fake client.
   *
   * @return \Gemini\Data\Content[]
   *   The contents sent in the generateContent request.
   */
  protected function getSentContents(ClientFake $client): array {
    $contents = [];
    $client->assertSent(GenerativeModel::class, callback: function (string $method, array $args) use (&$contents): bool {
      $contents = $args;
      return $method === 'generateContent';
    });
    return $contents;
  }

}
