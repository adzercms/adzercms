# Publishing an extension

In the [AdzerCMS extension catalog](https://adzercms.com/extensions) you can publish a module, an integration, a theme, a site template or a mini-app of your own, free or paid. The catalog is also open in the admin panel of every AdzerCMS site, in the Extensions section: an administrator finds your extension there and installs it with a button.

## Prepare the package

An extension is a Composer package of the `adzercms-module` type in a git repository. A free one needs a public repository, for a paid one a private repository will do. Start from the module skeleton and fill in `composer.json` as the [Writing a module](https://github.com/adzercms/adzercms/blob/main/docs/module-development.md#package) guide shows.

The catalog shows what the package says: the title and the description in the reader's language, the categories, the version, the `homepage` link and the source repository. The version is the latest stable one, or the default branch while there is none.

## Check it

The CI of the skeleton runs the [module check](https://github.com/adzercms/adzercms/blob/main/docs/module-development.md#module-check) on every push. Fix everything it finds before you publish. Every published version goes through the same check, and only then gets the verified mark. Before installing a version without the mark, a site asks the administrator to confirm it.

## Publish it on Packagist

This is how free extensions are distributed.

1. Submit the repository at [packagist.org](https://packagist.org/packages/submit) under the package name from `composer.json`.
2. Let Packagist pick up new pushes: [how to update packages](https://packagist.org/about#how-to-update-packages).
3. Release a version with a git tag such as `1.0.0` and push the tag. Leave `version` out of `composer.json`: Composer takes it from the tag.

## Or sell it on OPOTOPO

A paid extension is sold through your listing on [OPOTOPO](https://opotopo.com). Buyers get the package from the Composer repository of that marketplace, so don't publish it on Packagist.

1. Create a listing in Digital goods → Extensions: modules and plugins and name its package: Composer and the package name from `composer.json`. The vendor part of the name stays yours on OPOTOPO after the first package.
2. Connect the git repository of the package to the listing. OPOTOPO shows a deploy key and a webhook address: add the key to the deploy keys of the repository with read access, and the webhook for push events. Every tag with a version number such as `1.0.0` becomes a version.
3. Set the price in the variants of the listing and publish it.

In the catalog the extension has a price and a link to the listing. Once the catalog entry is published, the listing also joins the AdzerCMS collection on OPOTOPO. A site administrator buys the extension on OPOTOPO, connects their account on the Extensions page of the settings and installs it the same way as a free one.

## Add your author key

The key in the package tells the catalog that the extension is submitted by its author. A package without your key can't be added.

1. Sign in at [adzercms.com](https://adzercms.com) and open [My extensions](https://adzercms.com/extensions/mine). Copy the line with the key from there.
2. Paste it into `extra.adzercms` of `composer.json`, next to the bundle, the title and the description:

   ```json
   "extra": {
       "adzercms": {
           "bundle": "Acme\\Pigeon\\PigeonBundle",
           "title": {"en": "Pigeon SMS", "ru": "SMS голубями"},
           "description": {"ru": "SMS голубиной почтой"},
           "author": "<your key>"
       }
   }
   ```

3. Release a new version with the key.

Keep the key in later versions as well, without it the entry leaves the catalog.

## Add the entry

1. In My extensions, press the + Extension button and fill in the package name, the type and, if you have one, the address of a demo site.
2. Add screenshots in JPEG, PNG or WebP. The first one becomes the cover, dragging changes the order.
3. Save the entry and wait for the decision of the catalog operator. You get a notice when it is published or rejected, and My extensions shows the reason for a rejection as well.

Changes to a published entry are visible at once. If an entry has been rejected or withdrawn, correct and save it, and it goes back for review.

## Release new versions

Put a tag with the number of the new version and push it to the repository. The catalog refreshes the package data once a day, or at once when you save the entry in My extensions.
