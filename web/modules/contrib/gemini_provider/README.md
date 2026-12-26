# Gemini Provider

Gemini Provider connects
[Google's Gemini API](https://ai.google.dev/gemini-api/docs) to Drupal through
the [AI module](https://www.drupal.org/project/ai). Once it is configured,
features built on the AI module, such as AI Search, the CKEditor assistant and
AI Automators, can use Gemini models for chat, embeddings, image generation,
text to speech and speech to text.

For a full description of the module, visit the
[project page](https://www.drupal.org/project/gemini_provider).

To submit bug reports and feature suggestions, or to track changes, visit the
[issue queue](https://git.drupalcode.org/project/gemini_provider/-/work_items).

## Features

- **Chat** with text and image input, streamed responses, tool calling and
  structured output.
- **Embeddings** from text, images, or both, for semantic search and
  retrieval-augmented generation.
- **Text to image**, with a choice of aspect ratios.
- **Text to speech**, with a choice of preset voices and languages.
- **Speech to text** for common audio formats.
- **Safety settings** for each harm category.
- **Model lists from your API key**, filtered by what each operation supports.
- **Chat generation settings**, such as maximum output tokens and stop
  sequences.
- **Token usage reporting** for chat.

## Requirements

This module requires the following:

- Drupal 10 or 11.
- [AI](https://www.drupal.org/project/ai) 1.2 or later.
- [Key](https://www.drupal.org/project/key).
- The [google-gemini-php/client](https://github.com/google-gemini-php/client)
  library. Composer installs it with this module.
- A Gemini API key. This module sends requests to the Gemini API, an external
  Google service with free and paid tiers. Usage is billed by Google.

## Installation

Install as you would normally install a contributed Drupal module:

```sh
composer require drupal/gemini_provider
```

For further information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

## Configuration

1. Create a Gemini API key. See
   [Using Gemini API keys](https://ai.google.dev/gemini-api/docs/api-key).
2. Add it as a key at *Configuration » System » Keys*
   (`/admin/config/system/keys/add`).
3. Select that key in the Gemini provider settings at
   `/admin/config/ai/providers/gemini`. You can set the safety thresholds on
   the same page.
4. At *Configuration → AI → Default Models for AI Operations* (`/admin/config/ai/settings`), choose
   Gemini and a model for each operation type you want to use.
5. To try each operation type, enable the AI API Explorer module, which is part
   of the AI module, and go to `/admin/config/ai/explorers`.

## Resources

- [Gemini API documentation](https://ai.google.dev/gemini-api/docs)
- [Using Gemini API keys](https://ai.google.dev/gemini-api/docs/api-key)

## Maintainers

- Giorgi Jibladze (jibla) - https://www.drupal.org/u/jibla
- Lekso Surameli (lekso surameli) - https://www.drupal.org/u/lekso-surameli
