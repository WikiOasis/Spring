<?php
/**
 * ExampleConfiguration.php — the wizard Spring used to ship.
 *
 * Spring registers no steps, no routes and no flows of its own. A wizard that
 * configures a wiki is too particular to a farm for a default to be right for
 * anyone: which questions are worth asking, in what order, and what the answers
 * should mean are decisions only the farm can make. So the registry starts empty and
 * this file is the starting point rather than the behaviour.
 *
 * Two ways to use it. Either include it and adjust:
 *
 *     require_once "$IP/extensions/Spring/ExampleConfiguration.php";
 *     // Get straight to the point: no welcome page.
 *     $wgSpringIntroSteps = [ 'route' ];
 *     // Drop the sharing step.
 *     $wgSpringOutroSteps = [ 'finish' ];
 *
 * or copy the parts you want into LocalSettings.php and leave this alone. Copying is
 * the better idea for a farm that means to diverge, because then an upgrade cannot
 * change the wizard under you.
 *
 * Nothing here is required. A farm can register one step of its own and no others.
 *
 * Note on assigning these in LocalSettings.php: MediaWiki applies an extension's
 * config defaults *after* LocalSettings.php has run, and merges arrays with `+=`.
 * Since Spring's defaults are empty that does not matter here, but it is why
 * assigning into a sub-key of a *non-empty* extension default — say
 * $wgSpringSteps['welcome']['config']['title'] — replaces that whole key rather than
 * merging into it. Assign whole step definitions, as below.
 *
 * @var string $IP
 */

if ( !defined( 'MEDIAWIKI' ) ) {
	die( 'Not an entry point.' );
}

// The steps shown before the wizard branches, in order. A step ID that is not
// registered below is ignored rather than fatal, so this list can outlive a step.
$wgSpringIntroSteps = [
	'welcome',
	'route',
];

// The routes offered on the route step. With only one configured, the route step is
// skipped automatically; with none, the wizard is just the intro and outro steps.
$wgSpringFlows = [
	'template' => [
		'label' => 'Start from a template',
		'description' => 'Pick the sort of wiki you are making and we will choose sensible settings for it.',
		'icon' => 'cdxIconTemplateAdd',
		'steps' => [
			'template',
			'skins',
			'styling',
		],
	],
	'manual' => [
		'label' => 'Set it up myself',
		'description' => 'Go through each setting and decide for yourself.',
		'icon' => 'cdxIconSettings',
		'steps' => [
			'visibility',
			'editing',
			'extensions',
			'skins',
			'styling',
			'options',
			'import',
		],
	],
];

// The registry: step ID => ObjectFactory specification. 'class', 'services' and
// 'args' go to ObjectFactory; 'config' is handed to the step and is where its
// behaviour is set. A step is only shown if some list above or below names it.
$wgSpringSteps = [
	'welcome' => [
		'class' => 'WikiOasis\\Spring\\Steps\\WelcomeStep',
		'services' => [
			'MainConfig',
		],
		'config' => [
			'title' => 'Welcome to your new wiki',
			'description' => 'A few questions to get the important settings right. It takes about a minute.',
			'icon' => 'cdxIconLogoMediaWiki',
		],
	],
	'route' => [
		'class' => 'WikiOasis\\Spring\\Steps\\RouteStep',
		'services' => [
			'SpringStepRegistry',
		],
		'config' => [
			'title' => 'How would you like to set up?',
			'description' => 'Start from a template, or decide everything yourself.',
			'icon' => 'cdxIconLightbulb',
		],
	],
	'template' => [
		'class' => 'WikiOasis\\Spring\\Steps\\TemplateStep',
		'services' => [
			'SpringCatalogue',
			'SpringImportSources',
			'SpringStepRegistry',
			'MainConfig',
		],
		'config' => [
			'title' => 'What sort of wiki is this?',
			'description' => 'Pick the closest match and we will apply settings to suit it.',
			'icon' => 'cdxIconArticles',
			'required' => true,
		],
	],
	'visibility' => [
		'class' => 'WikiOasis\\Spring\\Steps\\PresetStep',
		'services' => [
			'ManageWikiModuleFactory',
		],
		'config' => [
			'title' => 'Who can read your wiki?',
			'description' => 'This can be changed later, but changing it does not hide '
				. 'pages that were public in the meantime.',
			'icon' => 'cdxIconLock',
			'default' => 'public',
			'required' => true,
			'requires-module' => 'core',
			'presets' => [
				'public' => [
					'label' => 'Public',
					'description' => 'Anyone can read your wiki, and search engines can index it.',
					'icon' => 'cdxIconUnLock',
					'private' => false,
				],
				'private' => [
					'label' => 'Private',
					'description' => 'Only members you approve can read your wiki.',
					'icon' => 'cdxIconLock',
					'private' => true,
				],
			],
		],
	],
	'editing' => [
		'class' => 'WikiOasis\\Spring\\Steps\\PresetStep',
		'services' => [
			'ManageWikiModuleFactory',
		],
		'config' => [
			'title' => 'Who can edit your wiki?',
			'description' => 'Choose how open editing should be. You can always adjust individual permissions later.',
			'icon' => 'cdxIconEdit',
			'default' => 'accounts',
			'required' => true,
			'requires-module' => 'permissions',
			'presets' => [
				'anon' => [
					'label' => 'Anyone',
					'description' => 'Visitors can edit without creating an account. Best for '
						. 'the most open wikis, and the most exposed to spam.',
					'icon' => 'cdxIconUserAnonymous',
					'grant' => [
						'*' => [
							'edit',
							'createpage',
							'createtalk',
						],
						'user' => [
							'edit',
							'createpage',
							'createtalk',
						],
					],
				],
				'accounts' => [
					'label' => 'Registered accounts',
					'description' => 'Anyone can create an account and edit. This is how most wikis work.',
					'icon' => 'cdxIconUserGroup',
					'grant' => [
						'user' => [
							'edit',
							'createpage',
							'createtalk',
						],
					],
					'revoke' => [
						'*' => [
							'edit',
							'createpage',
							'createtalk',
						],
					],
				],
				'approved' => [
					'label' => 'Approved members only',
					'description' => 'Only people you add to the editor group can edit. Everyone else can read.',
					'icon' => 'cdxIconUserRights',
					'grant' => [
						'editor' => [
							'edit',
							'createpage',
							'createtalk',
						],
					],
					'revoke' => [
						'*' => [
							'edit',
							'createpage',
							'createtalk',
						],
						'user' => [
							'edit',
							'createpage',
							'createtalk',
						],
					],
					'assignable-by' => [
						'editor' => [
							'bureaucrat',
							'sysop',
						],
					],
				],
			],
		],
	],
	'extensions' => [
		'class' => 'WikiOasis\\Spring\\Steps\\CatalogueStep',
		'services' => [
			'SpringCatalogue',
			'ManageWikiModuleFactory',
		],
		'config' => [
			'title' => 'Choose extensions',
			'description' => 'Add the features your wiki needs. Popular choices are '
				. 'listed first, and you can search for anything else.',
			'icon' => 'cdxIconPuzzle',
			'kind' => 'extensions',
			'multiple' => true,
		],
	],
	'skins' => [
		'class' => 'WikiOasis\\Spring\\Steps\\CatalogueStep',
		'services' => [
			'SpringCatalogue',
			'ManageWikiModuleFactory',
		],
		'config' => [
			'title' => 'Choose skins',
			'description' => 'Skins change how your wiki looks. Pick the ones to offer '
				. 'and which one readers see by default.',
			'icon' => 'cdxIconPalette',
			'kind' => 'skins',
			'multiple' => true,
			'default-setting' => 'wgDefaultSkin',
		],
	],
	'styling' => [
		'class' => 'WikiOasis\\Spring\\Steps\\StylingStep',
		'services' => [
			'SpringCatalogue',
			'ManageWikiModuleFactory',
		],
		'config' => [
			'title' => 'Add your logo',
			'description' => 'Give your wiki its own look. Anything you leave blank keeps the farm default.',
			'icon' => 'cdxIconImage',
			'fields' => [
				'logo' => [
					'label' => 'Logo',
					'help' => 'A full URL to an image. Upload it to your wiki first, then paste the file\'s URL here.',
					'setting' => 'wgLogo',
					'type' => 'url',
					'preview' => true,
				],
				'favicon' => [
					'label' => 'Favicon',
					'help' => 'The small icon shown in browser tabs. Usually a square version of your logo.',
					'setting' => 'wgFavicon',
					'type' => 'url',
				],
				'wordmark' => [
					'label' => 'Wordmark',
					'help' => 'An image of your wiki\'s name, shown instead of plain text by some skins.',
					'setting' => 'wgWordmark',
					'type' => 'url',
				],
			],
		],
	],
	'import' => [
		'class' => 'WikiOasis\\Spring\\Steps\\ImportStep',
		'services' => [
			'SpringImportSources',
		],
		'config' => [
			'title' => 'Start from a page set',
			'description' => 'Optional. Choose a set of ready-made pages to be copied into your wiki.',
			'icon' => 'cdxIconUpload',
			'optional' => true,
		],
	],
	'options' => [
		'class' => 'WikiOasis\\Spring\\Steps\\SettingsStep',
		'services' => [
			'ManageWikiModuleFactory',
			'MainConfig',
		],
		'config' => [
			'title' => 'A few more options',
			'description' => 'Optional extras. Leave anything you are unsure about as it is.',
			'icon' => 'cdxIconSettings',
			'optional' => true,
			'settings' => [
				'wgAllowUserCss' => [],
				'wgAllowUserJs' => [],
				'wgUseInstantCommons' => [],
			],
		],
	],
	'share' => [
		'class' => 'WikiOasis\\Spring\\Steps\\ShareStep',
		'services' => [
			'MainConfig',
			'TitleFactory',
		],
		'config' => [
			'title' => 'Share your wiki',
			'description' => 'Your wiki is set up. Tell people it exists.',
			'icon' => 'cdxIconShare',
		],
	],
	'finish' => [
		'class' => 'WikiOasis\\Spring\\Steps\\NextStepsStep',
		'services' => [
			'TitleFactory',
		],
		'config' => [
			'title' => 'What to do next',
			'description' => 'Your wiki is ready. Here are a few places to go from here.',
			'icon' => 'cdxIconCheck',
			'items' => [
				'recentchanges' => [
					'label' => 'See what is happening',
					'description' => 'Recent changes shows every edit to your wiki as it happens.',
					'page' => 'Special:RecentChanges',
					'icon' => 'cdxIconHistory',
				],
				'userrights' => [
					'label' => 'Invite people',
					'description' => 'Give other accounts the groups they need to help you run the wiki.',
					'page' => 'Special:UserRights',
					'icon' => 'cdxIconUserGroup',
				],
				'managewiki' => [
					'label' => 'Change any of this later',
					'description' => 'Everything the wizard just set can be changed at Special:ManageWiki.',
					'page' => 'Special:ManageWiki',
					'icon' => 'cdxIconSettings',
				],
			],
		],
	],
];

// The steps shown after the chosen route has finished, for the things that belong to
// every route.
$wgSpringOutroSteps = [
	'share',
	'finish',
];

// The bundles offered on the template step. A template is a set of answers to other
// steps, so it configures the wiki through the same code the manual route uses. It
// may also carry 'extensions', 'settings' and 'import' of its own.
$wgSpringTemplates = [
	'general' => [
		'label' => 'A general wiki',
		'description' => 'Open to readers, editable by anyone with an account.',
		'icon' => 'cdxIconArticles',
		'answers' => [
			'visibility' => [
				'preset' => 'public',
			],
			'editing' => [
				'preset' => 'accounts',
			],
		],
	],
	'private' => [
		'label' => 'A private wiki',
		'description' => 'Readable and editable only by members you approve.',
		'icon' => 'cdxIconLock',
		'answers' => [
			'visibility' => [
				'preset' => 'private',
			],
			'editing' => [
				'preset' => 'approved',
			],
		],
	],
];
