# Publishing an extension

In the [AdzerCMS extension catalog](https://adzercms.com/extensions) you can publish a module, an integration, a theme, a site template or a mini-app of your own, free or paid. The catalog is also open in the admin panel of every AdzerCMS site, in the Extensions section: an administrator finds your extension there and installs it with a button.

## Prepare the package

An extension is a Composer package of the `adzercms-module` type in a git repository. A free one needs a public repository, for a paid one a private repository will do. Start from the module skeleton and fill in `composer.json` as the [Writing a module](https://github.com/adzercms/adzercms/blob/main/docs/module-development.md#composerjson-of-a-module) guide shows.

The catalog shows what the package says: the title and the description in the reader's language, the categories, the version, the `homepage` link and the source repository. If there are several stable versions, the catalog shows the latest one. If there is no stable version yet, it shows the default branch.

## Check it

The CI of the skeleton runs the [module check](https://github.com/adzercms/adzercms/blob/main/docs/module-development.md#module-check) on every push. Fix the errors it finds before you publish. After you publish, every version goes through the same check again and gets the verified mark if there are no errors. A version without the mark can be installed too, but the site warns the administrator about it first.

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

In the catalog there is a price and a link to your listing next to the extension. When the extension appears in the catalog, the listing also joins the AdzerCMS collection on OPOTOPO. A site administrator buys the extension on OPOTOPO, connects their OPOTOPO account to the site once, on the Extensions page of the settings, and installs the extension with the same button as the free ones.

## Add your author key

The author key proves that the package is yours: only someone who changes the code of the package can add the key to `composer.json`. The catalog doesn't accept an extension without the key.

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

Don't remove the key in later versions: if you release a version without the key, the extension disappears from the catalog.

## Add the entry

1. In My extensions, press the + Extension button and fill in the package name, the type and, if you have one, the address of a demo site.
2. Add screenshots in JPEG, PNG or WebP. The first one becomes the cover, dragging changes the order.
3. Save the entry and wait for the decision of the catalog operator. You get a notice when it is published or rejected, and My extensions shows the reason for a rejection as well.

If you change an entry that is already published, the changes appear in the catalog at once. If the operator has rejected or withdrawn an entry, correct and save it: the operator will review the entry again.

## Release new versions

Tag the new version with its number and push the tag to the repository. The new version appears in the catalog within a day. To avoid waiting, open the entry in My extensions and save it again.
