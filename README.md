# The Semantilizer

## Simplify your semantic heading structure

The Semantilizer improves the SEO and accessibility of your TYPO3 Website and enhances your possibilities in creating
content. Extend the functionality of headlines with this easy-to-use tool that automatically validates and corrects your
heading structure.

Your content editors and your users will love it. Your SEO specialists and your designers will love it – and you’ll love
the Semantilizer, too, for sure!

![semantilizer during his work](./Resources/Public/Images/demo.gif)

## Installation

* Get the extension via composer: `composer require zeroseven/z7-semantilizer`
* Make sure the TypoScript setup gets included after the configuration of `fluid_styled_content` to override their
  partials for the headlines

## How it works

The Semantilizer divides the headline setup of website content elements into two different fields. By detaching the
semantic markup from the field `header_layout`, it becomes more simple and flexible for editors to e. g. change the font
size of a headline without changing its position in the headline hierarchy.

![detachment](./Resources/Public/Images/form.png)

The Semantilizer provides real-time validation in the TYPO3 backend. It instantly notifies you about illogical headline
structures which can then automatically be fixed with just one click. Within the TYPO3 Page module, you get a clear
overview of a page and its structure. Change the level of a headline directly in the overview, and the overview is updated
as soon as you move content elements by drag-and-drop.

![semantic overview](./Resources/Public/Images/overview.png)

### Overview

The overview is collapsed by default, so the page content does not shift when the headlines have been loaded. The color
and the text of the status show the result at a glance, and issues are additionally shown as notifications. Click on the
status to open the overview.

![status of the overview](./Resources/Public/Images/status.png)

### Multiple domains

Pages can run on other domains than the TYPO3 backend. The browser is not allowed to read such pages, so the backend loads
them on the server and passes the session of the backend user. No webserver, CORS or CSP configuration is needed, but:

* The domains must be part of the site configuration (base of the site or of a language). Only their port is requested,
  so a redirect to another port of the same domain is not followed
* The server must be able to reach these domains, incl. a valid certificate

### Validation

When displaying the headline structure of a page, the Semantilizer loads its frontend rather than just crawling
information from the database. That way, it automatically includes information from other extensions and backend layouts
– without any special configuration being necessary. It also includes headlines from RTE content and referenced content
elements. This feature makes the extension highly reliable and flexible, as the overview includes all headlines that can
possibly be there.

## Setup

### Render headlines

You’ll need to render your headlines via an extra ViewHelper in order to be able to edit or correct them automatically
in the backend overview. The `edit` attribute of the ViewHelper gives the Semantilizer all the necessary information
about the current headlines.

```html

<html xmlns:semantilizer="http://typo3.org/ns/Zeroseven/Semantilizer/ViewHelpers" data-namespace-typo3-fluid="true">

    <semantilizer:headline edit="{table: 'tt_content', uid: '{data.uid}', field: 'header_type'}" type="{data.header_type}">
        {data.header}
    </semantilizer:headline>

    <!-- Shorter syntax based on the syntax of TypoScript function getText:DB (https://docs.typo3.org/m/typo3/reference-typoscript/main/en-us/DataTypes/Properties/GetText.html#db) -->
    <semantilizer:headline edit="tt_content:{data.uid}:header_type" type="{data.header_type}">
        {data.header}
    </semantilizer:headline>

</html>
```

:bulb: _These infos will only be added to the headline if the editor is logged in to the TYPO3 backend and if the
request is made by the Semantilizer. Adding to that, a background check regarding the required editor access rights will
be made._

:warning: _The `content` argument is rendered as plain text and HTML special characters are escaped. If a headline needs
markup (e.g. a link), pass it as child content instead._

### Deactivate the Semantilizer

Let's take a detail page of the "news" extension: It can make sense to deactivate the Semantilizer. On a page like this,
you usually have different page content depending on parameters. Therefore you can disable the Semantilizer via TSconfig.

```tsconfig
tx_semantilizer.disabledPages := addToList(22)
```

The same configuration can be made for page types in general:

```tsconfig
tx_semantilizer.disabledDoktypes := addToList(33)
```

### Define validation areas

The Semantilizer checks the whole page `body` when standard settings are selected. If you want to have particular parts
of the page checked, this can be adjusted in TSconfig settings by providing the necessary `querySelector`:

```tsconfig
tx_semantilizer.contentSelectors = #main-content, .sidebar, div[role=banner]
```

### Connect headlines

Create logical connections between your headlines with the Semantilizer by assigning a `relationId` to a headline so
that others can connect to it. Now you can control their semantic markup either via the `ChildViewHelper` in a dynamic
hierarchical way (see example). Or you can use the `SiblingViewHelper` to unchangedly mirror the semantic markup on
connected headlines instead of making them hierarchical.

```html

<html xmlns:f="http://typo3.org/ns/TYPO3/CMS/Fluid/ViewHelpers" xmlns:semantilizer="http://typo3.org/ns/Zeroseven/Semantilizer/ViewHelpers" data-namespace-typo3-fluid="true">
    <semantilizer:headline type="{data.header_type}" relationId="product{data.uid}" class="content-header">{data.header}</semantilizer:headline>

    <f:for each="products" as="product">
        <div>
            <semantilizer:headline.child of="product{data.uid}" class="product-title">{product.header}</semantilizer:headline.child>
            <p>{product.description}</p>
        </div>
    </f:for>
</html>
```

:bulb: _As long as the `edit` attribute for the headline is set, there will be a standard fallback
of `[tablename]:[uid]` as `relationId`._

## Tips

If you want to make the labels of `header_layouts` more understandable, overwrite them like so:

```tsconfig
TCEFORM.tt_content.header_layout {
  removeItems = 1,2,3,4,5,6
  altLabels.. = Medium
  addItems {
    large = Large
    small = Small
    pink_sparkling_bouncing_header = 🦄
  }
}
```

## Development

The repository ships a DDEV environment with one TYPO3 installation per supported version. The extension is
symlinked into every installation, so changes are visible immediately.

```bash
ddev start
ddev setup all          # or: ddev setup 12 | 13 | 14
ddev typo3 13 cache:flush
```

| Version | Frontend / Backend |
|---------|--------------------|
| TYPO3 12.4 | https://v12.z7-semantilizer.ddev.site/typo3/ |
| TYPO3 13.4 | https://v13.z7-semantilizer.ddev.site/typo3/ |
| TYPO3 14.3 | https://v14.z7-semantilizer.ddev.site/typo3/ |

Login: `admin` / `Password1!` (local test instances only). The instances are seeded with pages that contain valid and
broken heading structures, a heading from the rich text editor and HTML injection payloads.

Without ELTS credentials (`auth.json` with `http-basic.elts.typo3.com`), TYPO3 12.4 is installed from the public
releases, which are affected by known security issues. Use these instances for local testing only.

Quality checks and tests run against the TYPO3 version installed in `.Build` (switch it with
`composer update --with "typo3/cms-core:^12.4" -W`):

```bash
ddev composer check     # composer normalize, PHP lint, PHP-CS-Fixer, PHPStan
ddev composer fix       # apply composer normalize and PHP-CS-Fixer
ddev composer test      # unit tests
ddev composer security  # composer audit (13.4 / 14.3)
```

The backend module is written in TypeScript (`Resources/Private/JavaScript/Backend`) and SCSS
(`Resources/Private/Scss/Backend`). The compiled files in `Resources/Public` are committed, so the extension works
without a build step. Use Node.js 24 (see `.nvmrc`):

```bash
npm ci
npm run build        # compile TypeScript (esbuild) and SCSS (sass, lightningcss)
npm run watch        # rebuild on changes
npm run check:types  # type check with tsc
npm test             # unit tests (Vitest)
npm run check        # type check, unit tests and verify that the committed files match the build
npm run test:e2e     # end-to-end tests in the DDEV instances (Playwright, run "ddev setup all" first)
```

Types of the TYPO3 backend modules used by the extension are declared in `Build/Types/typo3.d.ts`.

## Release notes:

### Version 5.0:

* Compatibility with TYPO3 12.4, 13.4 and 14.3 in one code base
* The `content` argument of the headline ViewHelpers is escaped now (security fix, also part of 4.1.5 and 4.3.4)
* The admin panel is ignored by removing it from the analysed page instead of hiding it via user TSconfig
* The overview in the page module is collapsed by default and shows the result as a colored status (based on an idea and
  work by Lukas Dörr, visionbites GmbH)
* Notifications are shown by default, as long as an editor has not switched them off. Before, the default of the toggle
  was never stored and editors only got notifications after switching them on
* Pages on other domains than the backend are loaded by the backend. This replaces the CORS headers of version 4.1.4
* Page cache is reliably disabled for Semantilizer requests, also if `disableNoCacheParameter` is set

### Version 4.0:

* Compatibility with TYPO3 12 (dropped support for TYPO3 10 and 11)
* Refactored JavaScript, based on TypeScript
* Working with [ES6 JavaScript modules](https://docs.typo3.org/m/typo3/reference-coreapi/main/en-us/ApiOverview/Backend/JavaScript/ES6/)

### Version 3.0:

* Refactored JavaScript based headline validation
* Refactored backend overview
* Custom viewHelpers

### Version 2.2

* Compatibility with TYPO3 11
* Switch from npm to yarn

### Version 2.1:

* Support multiple colPos (with ordering) depending on backend_layout

### Version 2.0:

* Refactoring of backend validation on PHP side
* Introduce dashboard widget for TYPO3 10 :tada:
* **Breaking change:** FixedTitleInterface has updated parameters, please adapt
