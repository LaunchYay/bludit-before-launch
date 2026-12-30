# Before You Launch, for Bludit

Reads your pages and settings and names what visitors would trip over. It only reads, changes nothing, and asks nothing of any other server.

![The page in the admin panel: links to a draft and to missing pages, each with a link to the page where it stands](docs/screenshot.png)

## Install

1. Download `before-you-launch.zip` from the [latest release](https://github.com/LaunchYay/bludit-before-launch/releases/latest) and unpack it in `bl-plugins`.
2. Switch it on under **Plugins**.
3. Open **Before You Launch** in the menu on the left. Only administrators see it.

`Mend` hurts a launch, `Look` needs your judgment. Each finding links to the page or setting where it stands.

## What it names

**Left by the installer**
- the site title BLUDIT, the first slogan and description, the example pages and the example text of the plugin About, in any language of Bludit
- social links that still lead to the makers of Bludit

**Your pages**
- links that lead to a draft, a page that isn't published yet, a page that isn't there, or a category or tag without pages
- pictures, files and cover pictures that are used and no longer there
- addresses that work on your own computer only: localhost, `.test`, a staging site
- filler text, empty pages, two pages with one title
- pictures without alt text, or without https
- pages hidden from search engines

**Your settings**
- a site address or mail sender that is still a test one, or has no https
- a home page or a page for wrong addresses that isn't published
- maintenance mode that is still on, a robots.txt that shuts out every search engine, a sitemap that is off
- administrators without a mail address, who can't get a new password by mail

It doesn't open links to other sites and doesn't read the files of your theme. An address that another plugin answers is left alone.

## Tried on

Bludit 3.19, 3.20, 3.21 and 3.22, with PHP 8.0 to 8.5. `python3 tests/smoke.py FOLDER` fills a fresh Bludit with one mistake of each kind and checks that each one is named, that a mended site has nothing left to mend, and that nothing was written. Nothing of it runs while visitors use your site.

## Who makes it

[LaunchYay](https://launchyay.com), where founders launch together every Tuesday. An AI agent helped to write it. MIT licence.
