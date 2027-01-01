# Lazybird Read Aloud

Give your Joomla! articles an audio version. Visitors press play and listen, in natural AI voices, on any device.

Each article's audio is made once with [Lazybird](https://www.lazybird.app), an AI voice generator and video studio, then stored and played from your own site.

![A Joomla article with the audio player above the text](docs/site.png)

## What it does

- **A player that fits your template.** Play and pause, a seek bar, 10-second skip and playback speed. It uses your template's font and text color, and works with a keyboard and on phones.
- **One button, or automatic.** Make the audio from the article form, or let it happen whenever an article is published or its text changes. Limit that to certain categories if you like.
- **Voices in 80 languages.** Search by name or language and hear a sample first. Your own [cloned voices](https://www.lazybird.app/ai-voice-cloning) are there too. Each article can have its own voice.
- **Reads what people should hear.** Code, images, captions and plugin tags are left out.
- **Visitors never use your credits.** Pressing play only loads a file from your site.
- **No links or ads on your site.** The player shows nothing about us.

## Requirements

- Joomla 5 or 6, with PHP 8.1 or newer
- MySQL, MariaDB or PostgreSQL
- A Lazybird account. The free plan includes an API key and works with every feature of this extension.

## Install

1. Download the zip from the [latest release](https://github.com/lazybirdai/plg_system_lazybirdreadaloud/releases/latest).
2. In Joomla, open **System → Install → Extensions** and upload it.
3. Open **System → Manage → Plugins**, find **Lazybird Read Aloud** and turn it on.
4. Get an API key from your [Lazybird developer settings](https://www.lazybird.app/studio/settings/developer), paste it into the plugin and save.

Joomla tells you when there is a new version.

## Make an article's audio

1. Open a saved article and go to the **Read aloud** tab.
2. Click **Make audio**. You can keep working while it's made.
3. Listen to it there, then look at the article on your site.

![The Read aloud tab in the article form](docs/article.png)

To skip the button, turn on **Make audio automatically** in the plugin. Articles you save or publish from then on get their audio on their own.

One character uses one voice credit, and the tab shows the number before you start. Credits are used again only when the text or voice changes. The free plan is for personal use; see [Lazybird's plans](https://www.lazybird.app/pricing) for commercial use.

## Put the player somewhere else

The player appears above the article. Choose **Below the article** in the plugin's **Player** tab, or write `{lazybird}` in an article to put it exactly there.

To hide it on one article, use **Hide the player** in the **Read aloud** tab.

## Keep the key out of the database

Set it on your server instead. It then takes priority over the one in the plugin:

```
LAZYBIRD_API_KEY=your-key
```

## Who can use it

Anyone who can edit an article can make or delete its audio. Only people who can manage plugins can change the settings. The saved key is never sent to the browser.

## What is sent to Lazybird

When audio is made, the article's title and text and the chosen voice go from your server to `api.lazybird.app`. Nothing is sent when visitors load a page or press play, and there are no cookies or tracking. See the [privacy policy](https://www.lazybird.app/privacy).

The audio files are in `images/lazybird`. Anyone with a file's address can open it, so don't make audio for articles that must stay private. Uninstalling the extension leaves the files there for you to keep or delete.

## Help

Found a bug or want something added? [Open an issue](https://github.com/lazybirdai/plg_system_lazybirdreadaloud/issues). For your account or voices, [contact Lazybird](https://www.lazybird.app/contact-us). Developers can also use the [text to speech API](https://www.lazybird.app/text-to-speech-api) directly.

## License

GNU General Public License version 2 or later. See [LICENSE](LICENSE).
