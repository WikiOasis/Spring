# Spring

An onboarding wizard for new wikis on a [ManageWiki](https://github.com/miraheze/ManageWiki) farm.

The first time someone who can configure a wiki visits it, Spring opens a Codex
dialog and walks them through the settings a new wiki usually needs — who can read
it, who can edit it, which extensions and skins it has, what it looks like — and
then offers them something to post about it. Everything it does, it does through
ManageWiki, so the result is indistinguishable from having filled in
`Special:ManageWiki` by hand, and is logged the same way.

Every part of the wizard is configuration — Spring registers no steps of its own, and
a farm decides which questions are asked, in what order, and what the answers mean.
`ExampleConfiguration.php` is a complete wizard to start from.

## Requirements

* MediaWiki 1.45+
* ManageWiki
* PHP 8.1+

## Installation

```php
wfLoadExtension( 'Spring' );
```

Then run `maintenance/update.php` to create the `spring_onboarding` table, which is
created in the `virtual-managewiki` database alongside ManageWiki's own tables so
that a farm can see which of its wikis have been set up.

Spring needs at least one ManageWiki module enabled in
`$wgManageWikiModulesEnabled` to be of any use; each step declares which module it
needs and drops out if the farm does not hand that module out.

## Spring ships no wizard

`$wgSpringSteps`, `$wgSpringFlows`, `$wgSpringIntroSteps`, `$wgSpringOutroSteps` and
`$wgSpringTemplates` are all **empty by default**. A wizard that configures a wiki is
too particular to a farm for a default to be right for anyone — which questions are
worth asking, in what order, and what the answers should mean are decisions only the
farm can make — so the registry starts empty and there is nothing to un-configure.

Until a farm registers steps, `Special:Spring` says so and the wizard does not open
by itself. That is reported as an unfinished installation rather than as an error,
which is what it is.

`ExampleConfiguration.php`, in the extension directory, is a complete working wizard —
the one Spring used to ship. Either include it and adjust:

```php
wfLoadExtension( 'Spring' );
require_once "$IP/extensions/Spring/ExampleConfiguration.php";

// Get straight to the point: no welcome page.
$wgSpringIntroSteps = [ 'route' ];
// One route, so the route step disappears on its own.
unset( $wgSpringFlows['template'] );
```

or copy the parts you want into `LocalSettings.php` and leave it alone. Copying is
the better idea for a farm that means to diverge, because then an upgrade cannot
change the wizard underneath it.

> One MediaWiki wrinkle worth knowing: extension config defaults are applied *after*
> `LocalSettings.php` runs, and arrays are merged with `+=`. Since Spring's defaults
> are empty that does not bite here, but it is why assigning into a sub-key of a
> non-empty extension default replaces that whole key rather than merging into it.
> Assign whole step definitions.

## Spring ships no wording either

Spring's own messages are only the parts of it that are the same on every farm: its
buttons, its errors, its progress and completion text, its log and its API help. The
words a farm chose — what each step is called, how a route describes itself, what a
preset promises, what a template is for — are **not** in Spring. They live wherever
the farm keeps its own messages, and the configuration names the keys:

```php
$wgSpringSteps['visibility']['config']['title-message'] = 'myfarm-spring-step-visibility';
$wgSpringFlows['manual']['label-message'] = 'myfarm-spring-flow-manual';
```

Every label in Spring's configuration accepts either form: `label` for literal text or
`label-message` for a key. `title`, `description`, `help`, and the labels on presets,
templates, template bullets, styling fields, next-step items and import sources all
work the same way, and `Labels::resolve()` handles both on the server — so a farm's own
keys need no ResourceLoader registration.

`ExampleConfiguration.php` uses **literal English** throughout rather than message
keys, so that it depends on nothing and works the moment it is included. A farm that
wants its wizard translated moves that wording into its own messages and swaps `label`
for `label-message`. WikiOasis does this in `WikiOasisMagic`, under
`wikioasis-spring-*`.

> `SpringStep::getTitle()` still falls back to `spring-step-<id>` when a step's config
> names no title, but Spring no longer ships any such message — so the fallback is now
> a farm's opportunity to define one, and a step with neither falls back to its ID.
> Give every step a `title` or a `title-message`.

### The welcome step's body

`WelcomeStep` takes a `body-message`: an interface message, parsed as a block, shown
above the site name. Because it is parsed wikitext it can carry paragraphs, lists,
links and magic words, so it is where a farm puts whatever a new bureaucrat should
read first.

```php
$wgSpringSteps['welcome']['config']['body-message'] = 'myfarm-spring-welcome-body';
```

```
Welcome to '''{{SITENAME}}''', your new wiki.

This wizard sets up:
* who can read and edit it
* which extensions and skins it has

Everything here can be changed later at [[Special:ManageWiki]].
```

It is trusted like a sitenotice, because that is what it is — an interface message a
sysadmin wrote. Without one, the step shows the site name and the description from the
dialog header, which is enough but not much.

## Icons

Every step, route, preset, template, next-step item and share platform may name a
[Codex icon](https://doc.wikimedia.org/codex/latest/icons/all-icons.html) in its
configuration. `SpringIcons` collects them all — walking the configuration, so a farm's
own icon reaches the client without being registered anywhere — and hands them to
`CodexModule`.

A step's icon appears beside the "Step 3 of 8" line at the top of its body. It cannot
go next to the title, because `CdxDialog` takes its title as a string.

> A name that looks like an icon but is not one — `cdxIconMagicWand`, say, which sounds
> plausible and does not exist — is not an error anywhere. Codex simply omits it, and
> the step renders no icon with nothing to say why. Spring therefore logs
> `these icon names are not Codex icons and will not render: …` on its own **`Spring`**
> channel, which is where everything it had to ignore goes: an unrenderable setting
> type, an import source that has gone away, a step that could not be built. Give it a
> destination, or none of it is visible:
>
> ```php
> $wgDebugLogGroups['Spring'] = '/var/log/mediawiki/spring.log';
> ```

## How it fits together

```
$wgSpringIntroSteps ──┐
                      ├─→ the ordered list of steps for a run
$wgSpringFlows ───────┤     (intro steps, the chosen route's steps, outro steps)
$wgSpringOutroSteps ──┘
                              │
                              ▼
$wgSpringSteps ──→ StepRegistry ──→ ISpringStep ──→ ChangeSet ──→ ChangeApplicator
                                                        │               │
                                                        │               ▼
                                                        │          ManageWiki
                                                        │
                                                        └─→ SpringImportJob ──→ pages
```

A step never writes to the wiki. It stages what its answer means on a `ChangeSet`,
and only once **every** answer has validated does `ChangeApplicator` commit,
touching each ManageWiki module once rather than once per step.

Everything on the `ChangeSet` goes through ManageWiki, with one exception: pages. An
XML import a template asked for is neither a ManageWiki module nor fast enough to do
in the request, so it is handed to the job queue after the commit has succeeded.

That is not a transaction. ManageWiki offers none across its modules, so the modules
are committed one after another and a failure that only shows up during a later
commit — an install script that will not run, say — leaves the earlier ones applied.
Everything that *can* be checked up front is, which makes that window small, but it
is not closed.

The order it commits in is deliberate: **visibility → extensions → settings →
permissions**. Visibility comes first because an extension may be restricted to
private wikis. Extensions come before settings because a setting can name an
extension it needs, and because `$wgDefaultSkin` cannot point at a skin that is not
enabled yet. Permissions come last so the wizard's answers win over the groups
ManageWiki adds by itself when a wiki turns private.

## The two example routes

`ExampleConfiguration.php` defines two, and the route step is skipped automatically
if a farm configures only one:

| Route | Steps |
| --- | --- |
| `template` | template → skins → styling → share → finish |
| `manual` | visibility → editing → extensions → skins → styling → options → import → share → finish |

A **template** is a bundle of answers to other steps. `TemplateStep` applies them
by handing each one to the step it belongs to, so the template route and the manual
route run identical code — and a farm adding a template does not need to know how
visibility or permissions are actually applied, only which answer it wants:

```php
$wgSpringTemplates['fandom'] = [
	'label' => 'A fan wiki',
	'description' => 'Public, open to accounts, with the media extensions on.',
	'icon' => 'cdxIconHeart',
	'bullets' => [ 'Anyone can read it', 'Accounts can edit' ],
	'answers' => [
		'visibility' => [ 'preset' => 'public' ],
		'editing' => [ 'preset' => 'accounts' ],
		'extensions' => [ 'items' => [ 'visualeditor', 'pageimages' ] ],
	],
];
```

### Bringing pages with it

A template may name one of the farm's prepared XML dumps, so that "a wiki like this"
can mean a wiki that already has its help pages, its templates and its main page
written:

```php
$wgSpringImportDirectory = '/srv/mediawiki/spring-imports';

$wgSpringImportSources['fandom-starter'] = [
	'label' => 'Fan wiki starter pages',
	'file' => 'fandom-starter.xml',
];

$wgSpringTemplates['fandom']['import'] = 'fandom-starter';
```

`import` takes one key or a list of them.

The **import** step offers the same sources directly, so a wiki set up by hand does
not have to take a whole template to get a set of help pages. Both paths stage the
same thing and queue identical jobs. A farm can put a right on the step if page sets
should not be offered to everyone the wizard is:

```php
$wgSpringSteps['import']['config']['required-right'] = 'import';
```

Nothing about any of this is reachable by a user: the wizard offers no file field, the
API accepts no path, and a template or an answer names a **key** rather than a file.
Keys are checked against what the farm offers before anything is staged, so a
hand-made request asking for `../../etc/passwd` is refused by name rather than quietly
dropped. Completing the wizard queues a `SpringImportJob` carrying that key, and the
job resolves it against `$wgSpringImportSources` when it runs — so a job already
sitting in the queue cannot be turned into one that reads a different file, because
the key still has to be one the farm offers by then.

`$wgSpringImportDirectory` is the boundary, and it is enforced with `realpath()`:
anything resolving outside it is refused, including `../`, an absolute path
elsewhere, and a sibling directory whose name merely begins with the same
characters. With no directory configured, a source must give an absolute path that
already exists, so that a relative one is never resolved against whatever the job
runner's working directory happens to be.

The import is a job and not part of the request for two reasons. A template wiki can
run to thousands of revisions; and by the time it would run, ManageWiki has already
committed everything else and cannot take it back, so an import that fails must not
fail the wizard. It never retries — every way it can fail is a fact about the farm's
configuration or its file, and none of them are fixed by running again. Failures go
to the `Spring` log channel; successes go to `Special:Log/spring` under `import`, so
a wiki whose pages appeared some minutes after the wizard closed has something to
show for it.

Because the pages arrive after the wizard has closed, the summary says so rather than
implying they are already there.

## Farm-wide defaults

A farm can decide what a new wiki starts with, without deciding it for good:

```php
$wgSpringDefaultExtensions = [ 'visualeditor', 'wikieditor', 'cite' ];
$wgSpringDefaultSkins = [ 'vector-2022' ];
```

These are **ticked, not forced**. They arrive selected on the extensions and skins
steps, labelled *On by default* so it is clear why, and unticking one is all it takes
to not have it. A default the wiki is not permitted — an extension restricted to
private wikis, on a public one — is left unticked rather than ticked and then refused
when the wizard is finished.

Precedence is: **a template overrides the farm, and the user overrides both.**

On the template route the extensions step is not shown, so `TemplateStep` applies the
farm defaults itself — unless the template has taken the decision, which it has if it
names `extensions`, answers a catalogue step in `answers`, or sets
`'default-extensions' => false`. A farm that puts the extensions step on the template
route as well should set `'default-extensions' => false` on the template step, or
unticking a default there would be undone by the template.

A single step can differ from the farm without changing the farm, through its own
`defaults`:

```php
$wgSpringSteps['extensions']['config']['defaults'] = [ 'visualeditor' ];
```

## The language of the wizard

The wizard can be read in any language MediaWiki has messages for, chosen from a
control in the dialog. This changes **who is reading the wizard, not what language
the wiki is in** — it writes nothing, and the wiki's `$wgLanguageCode` is untouched.

It has to do two things, because the wizard's text comes from two places. Titles,
descriptions and every other configured label are resolved on the server, so the
payload is fetched again with `uselang`. The chrome — buttons, errors — comes from
the module's message bundle, which ResourceLoader delivered in the user's interface
language, so those keys are fetched separately and put back into `mw.messages`.
Answers already given survive the switch.

```php
// Offer a short list rather than all 500-odd.
$wgSpringWizardLanguages = [ 'en', 'fr', 'de', 'es', 'ja' ];
```

Languages are named by autonym: someone looking for their own language is looking for
the word they call it, not for its name in English.

## Configuring the steps

### Reordering, dropping and adding

The order is the lists, and nothing else:

```php
// Get straight to the point: no welcome page.
$wgSpringIntroSteps = [ 'route' ];

// Ask about styling before extensions on the manual route.
$wgSpringFlows['manual']['steps'] = [
	'visibility', 'editing', 'styling', 'extensions', 'skins',
];

// Drop the share step entirely.
$wgSpringOutroSteps = [];
```

A step ID that is not in `$wgSpringSteps` is ignored rather than fatal, so an
ordering list can outlive the step it names.

### Changing what a step does

Both "who can view" and "who can edit" are the same class, `PresetStep`, with
different presets behind them. What a preset *means* is data, so a farm can redefine
an option, add one, or replace the set without writing any PHP. A preset may carry
any combination of `private`, `grant`, `revoke`, `assignable-by`, `settings` and
`extensions`:

```php
$wgSpringSteps['editing']['config']['presets']['admins'] = [
	'label' => 'Administrators only',
	'description' => 'Only administrators can edit.',
	'icon' => 'cdxIconUserRights',
	'revoke' => [
		'*' => [ 'edit', 'createpage', 'createtalk' ],
		'user' => [ 'edit', 'createpage', 'createtalk' ],
	],
	'grant' => [ 'sysop' => [ 'edit', 'createpage', 'createtalk' ] ],
];
```

Every label may be given either literally (`label`) or as a message key
(`label-message`). Both are resolved on the server, so a farm's own message keys
work without having to get them into a ResourceLoader module.

### Pinning extensions and skins

Spring does not measure anything about the farm. What appears at the top of the
extensions and skins steps is whatever the farm puts there, in order; everything
else is reachable through the step's search box:

```php
$wgSpringHighlightedExtensions = [
	'visualeditor', 'codemirror', 'templatestyles', 'cite', 'pageimages',
	'shortdescription', 'categorytree', 'echo', 'discussiontools',
	'multimediaviewer', 'scribunto', 'parserfunctions', 'moderation',
	'checkuser', 'abusefilter',
];

$wgSpringHighlightedSkins = [ 'citizen', 'vector-2022', 'timeless', 'monobook', 'cosmos' ];
```

Because ManageWiki keeps skins in `$wgManageWikiExtensions` alongside extensions,
told apart only by their section, `$wgSpringSkinSections` says which sections are
skins. `$wgSpringExtensionSections` can narrow the extensions step to particular
sections; empty means everything that is not a skin.

### Skins the farm installs everywhere

The skins step also picks `$wgDefaultSkin`, and a skin can only be the default if the
wiki will actually have it — so a skin the catalogue hands out has to be selected on
the step before it can be chosen as the default.

That rule is wrong for a skin the farm loads on every wiki itself, in
`LocalSettings.php` rather than through ManageWiki. Vector is the usual case: it is
loaded everywhere *and* listed in the catalogue, so it was refused as a default unless
it happened to be ticked — even though nothing answered on that step could take it
away. `$wgSpringSkinDefaultAdd` names those skins:

```php
// Loaded on every wiki by wfLoadSkins(), so always available as the default.
$wgSpringSkinDefaultAdd = [ 'vector', 'vector-2022', 'citizen', 'timeless' ];
```

They are offered as the default whatever the step was answered with, and never have to
be selected first. They are also added to the option list even when `SkinFactory` does
not report them as installed, for a farm that loads a skin in a way it cannot see.

These are **MediaWiki skin keys**, as `$wgDefaultSkin` takes them, not ManageWiki keys:
loading Vector gives you both `vector` and `vector-2022`, and they are different
defaults. Everything not named here is unchanged — a catalogue skin still has to be
selected, and a key that is no skin at all is still refused.

Extensions the wiki is not *allowed* — by the user's rights, the wiki's privacy, or
its size — are shown as unavailable and cannot be selected.
`$wgSpringHideUnavailable` leaves them out instead.

### Dependencies and conflicts

ManageWiki records these in `$wgManageWikiExtensions`, as `requires.extensions` and
`conflicts`, and enforces both when it commits. Spring reads them too, so that the
user finds out while choosing rather than when finishing:

* Ticking something also ticks whatever it plainly needs, following the chain, as
  long as the same step offers it and the wiki is allowed it.
* Anything left unmet is called out on the row and summarised above the list —
  either-or requirements (`requires` may nest an array to mean "any one of these")
  and requirements belonging to a *different* step, which this step cannot tick.
* Conflicts are flagged as soon as both sides are selected, and reported once rather
  than once per side.

Dependencies are deliberately **not** part of whether an entry is "available".
Which extensions the wiki will have is the thing the step is deciding, so judging a
dependency against the set that was enabled before the wizard ran would mark an
extension unavailable even as its dependency is being ticked beside it.

The authoritative check is `Catalogue::validateSelection()`, run over the finished
set before the first write. It has to work that way for three reasons: an extension
can depend on a *skin*, chosen in a different step — `mobilefrontend` needing
`minervaneue` is a real example; a template or preset can enable something no step
displayed; and ManageWiki reports these problems only once it is already committing.
It also checks conflicts in both directions, which ManageWiki does not — ManageWiki
only notices a conflict declared by an already-enabled extension against one being
turned on, so enabling A, which declares a conflict with an already-enabled B, gets
past it.

### Styling

Every field on the styling step names a ManageWiki setting, so a farm whose logo
lives somewhere other than `$wgLogo`, or which wants to ask about something else
here, changes the `fields` array:

```php
$wgSpringSteps['styling']['config']['fields']['banner'] = [
	'label' => 'Banner image',
	'setting' => 'wgSiteBanner',
	'type' => 'url',
	'preview' => true,
];
```

Types are `url`, `text` and `skin`. A field left blank is not written, so a wiki
that skips the logo keeps the farm default rather than ending up with none.

> A `skin` field is supported but not configured by default: the **skins** step
> already sets `$wgDefaultSkin`, and it is the step that knows which skins are
> being enabled, so it can refuse a default the wiki will not have. Two steps
> writing one setting is last-one-wins, and styling runs after skins — so if you
> add a `skin` field here, take `default-setting` off the skins step in exchange.

### Other ManageWiki settings

The **options** step offers whatever else the farm thinks a new wiki should be asked
about, straight from `$wgManageWikiSettings`. It names settings, not fields:
everything else about a setting — its label, its help text, the type of control it
needs, its choices — already exists in ManageWiki, and repeating that here would mean
two places to change when a farm rewords something.

```php
$wgSpringSteps['options']['config']['settings'] = [
	'wgUseInstantCommons' => [],
	// Only where the wizard should word it differently from the full settings form.
	'wgAllowUserJs' => [ 'label' => 'Let users write their own scripts' ],
];
```

A plain list of names works too. The control follows the setting's ManageWiki type,
and so does the shape of the value written:

| ManageWiki type | Control | Written as |
| --- | --- | --- |
| `check` | checkbox | boolean |
| `text`, `language`, `timezone` | text field | string |
| `url` | text field, validated as a URL | string |
| `integer` | number field | integer |
| `list` | select of the type's own options | the option's value |

Anything else — `matrix`, `preferences`, `usergroups`, `userrights`, `wikipage(s)`,
`skin`, `list-multi` — is left out rather than guessed at, because a control that
writes the wrong shape of value into ManageWiki is worse than no control. Both that
and a setting ManageWiki does not define at all are logged on the `Spring` channel,
so a farm that names one finds out.

Answers are validated per type before anything is written: a `list` value that is not
one of the options, a non-numeric `integer`, a `url` that is not a URL, a `check` that
is not a boolean and a `text` that is not a string are all refused by name. A setting
the step never offered is ignored, since `apply()` only ever walks its own field list —
so an answer naming `wgSecretKey` writes nothing.

Unlike the styling step, a blank answer here means something — unticking a box is an
answer — so a value is written whenever it differs from what the wiki has now, and
left alone when it does not. That keeps the wizard from filling `mw_settings` with
rows that only repeat the farm's defaults.

### Sharing

Each platform is a URL template. `{url}`, `{text}` and `{sitename}` are substituted,
URL-encoded:

```php
$wgSpringSharePlatforms['lemmy'] = [
	'label' => 'Lemmy',
	'url' => 'https://lemmy.world/create_post?url={url}&title={text}',
];
```

### Where next

The **finish** step ends the run with a short ruled list of things worth doing now,
because a wizard that configures a wiki and then simply closes leaves the person who
ran it looking at the page they started on. It asks nothing and stages nothing; it is
a step so that it can be reordered, reworded or dropped like any other.

```php
$wgSpringSteps['finish']['config']['items'] = [
	'import' => [
		'label-message' => 'myfarm-next-import',
		'description-message' => 'myfarm-next-import-desc',
		'page' => 'Special:Import',
		'icon' => 'cdxIconUpload',
	],
	'docs' => [
		'label' => 'Read the farm documentation',
		'url' => 'https://meta.example.org/wiki/Help',
	],
];
```

An item names either a `page` on this wiki or an external `url`; a `page` that is not
a title MediaWiki can parse is dropped rather than linked to nowhere. Three are
configured by default — recent changes, user rights, and `Special:ManageWiki`.

Every configured item is shown, whatever rights the user holds. What the farm
configures is what appears, and someone who follows a link they cannot use gets the
ordinary permission error, which says more than a silently missing row would. Links
open in a new tab, because this is the last page of a run that has not been applied
yet and following one in place would abandon it.

### Writing a step

A step is any class implementing `ISpringStep`; `SpringStep` handles the parts that
come from configuration. Entries in `$wgSpringSteps` are ObjectFactory
specifications, so a step can ask for services — its constructor takes the step ID
and its `config` array first, then whatever `services` lists:

```php
$wgSpringSteps['welcome-video'] = [
	'class' => 'MyFarm\\Spring\\VideoStep',
	'services' => [ 'MainConfig' ],
	'config' => [ 'component' => 'myfarm-video-step', 'optional' => true ],
];
$wgSpringIntroSteps[] = 'welcome-video';
```

The client side matches: load a module of your own and register a Vue component for
the name in `component`. The registry is reactive, so registering after the wizard
has already opened is fine — the step redraws.

```javascript
mw.loader.using( 'ext.spring.wizard' ).then( function () {
	mw.spring.registerStep( 'myfarm-video-step', require( './VideoStep.vue' ) );
} );
```

A component receives `step`, `answer` and `wizard` props and emits `update:answer`
with the whole answer object. A step whose component cannot be found is shown as
unsupported rather than stopping the run.

One convention is worth knowing: if an answer contains a `flow` key, the wizard
treats it as choosing a route. That is all `RouteStep` does, which is what lets a
farm replace the route step with its own.

## Other configuration

| Variable | Default | Meaning |
| --- | --- | --- |
| `$wgSpringEnabled` | `true` | Master switch. Off means `Special:Spring` reports it is switched off. |
| `$wgSpringAutoOpen` | `true` | Whether the wizard opens by itself. Off means it is only reachable from `Special:Spring`. |
| `$wgSpringRequiredRight` | `managewiki-core` | The right the wizard is offered on. |
| `$wgSpringAllowDismiss` | `true` | Whether it can be dismissed without being completed. |
| `$wgSpringHelpUrl` | `''` | Linked from the wizard footer. Empty hides the link. |
| `$wgSpringLogManageWikiChanges` | `true` | Whether changes also go to `Special:Log/managewiki`. |
| `$wgSpringShareUrl` | `''` | What the share step shares. Empty uses the wiki's main page. |
| `$wgSpringSkinKeyOverrides` | `[]` | For skins whose ManageWiki key is not the lowercased skin name. |
| `$wgSpringSkinDefaultAdd` | `[]` | Skin keys the farm installs everywhere; always allowed as the default. |
| `$wgSpringDefaultExtensions` | `[]` | Extensions ticked for a new wiki. Untickable; templates override. |
| `$wgSpringDefaultSkins` | `[]` | The same, for the skins step. |
| `$wgSpringImportSources` | `[]` | XML dumps a template may import, keyed. Users cannot reach these. |
| `$wgSpringImportDirectory` | `''` | The directory import filenames are resolved inside, and may not leave. |
| `$wgSpringWizardLanguages` | `[]` | Languages the wizard may be read in. Empty offers all of them. |

## State, permissions and logs

Progress is recorded **per wiki**, not per user: the wizard configures the wiki, so
once it has been finished — or deliberately dismissed — it is finished for everyone
who could have run it. A run left partway is resumed where it stopped.

`Special:Spring` reports where a wiki has got to and reopens the wizard. Users with
the `spring-reset` right also get a *Start over* button, which forgets the state so
the wizard is offered again; what it configured is left in place, since undoing that
is `Special:ManageWiki`'s job.

Spring writes to `Special:Log/spring` (`complete`, `dismiss`, `import`, `reset`), and
each ManageWiki module it commits writes its own entry to `Special:Log/managewiki`.
The `import` entry is written by the job rather than by the request, so it appears
once the pages actually have.

## A note on ManageWiki core modules

ManageWiki's default `CoreModule` leaves `isPrivate()`, `markPrivate()` and the
extra-field methods unimplemented — on a real farm those come from a provider
supplied through the `ManageWikiCoreProvider` hook, as CreateWiki does. Spring
therefore keeps its own state in its own table rather than in core extra-field data,
and the visibility step declares that it needs the `core` module. On a farm with no
core provider, marking a wiki private silently does nothing, so leave `visibility`
out of your flows there.

## API

| Module | Purpose |
| --- | --- |
| `action=query&list=springwizard` | The wizard: its routes, its steps, and how far this wiki has got. |
| `action=springonboarding` | `save`, `complete`, `dismiss` or `reset` a run. |

The wizard is fetched on demand rather than embedded in every page's JavaScript
configuration, because the extension catalogue on a large farm runs to hundreds of
entries.

## Licence

GPL-3.0-or-later.
