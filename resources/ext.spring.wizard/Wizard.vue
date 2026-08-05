<template>
	<div class="ext-spring">
		<div v-if="isSpecial" class="ext-spring__launcher">
			<cdx-button
				action="progressive"
				weight="primary"
				@click="openWizard"
			>
				{{ msg( 'spring-button-open' ) }}
			</cdx-button>

			<cdx-button
				v-if="canReset"
				weight="quiet"
				:disabled="busy"
				@click="reset"
			>
				{{ msg( 'spring-button-reset' ) }}
			</cdx-button>
		</div>

		<cdx-dialog
			v-model:open="open"
			class="ext-spring-dialog"
			:title="dialogTitle"
			:subtitle="dialogSubtitle"
			:use-close-button="true"
			@update:open="onToggle"
		>
			<div
				v-if="languages.length > 1 && !finished"
				class="ext-spring-dialog__language"
			>
				<cdx-icon
					class="ext-spring-dialog__language-icon"
					:icon="icons.cdxIconLanguage"
					size="small"
				></cdx-icon>

				<cdx-select
					class="ext-spring-dialog__language-select"
					:selected="language"
					:menu-items="languageOptions"
					:disabled="busy || loading"
					:aria-label="msg( 'spring-language-label' )"
					@update:selected="changeLanguage"
				></cdx-select>
			</div>

			<div v-if="loading" class="ext-spring-dialog__loading">
				<cdx-progress-bar
					:aria-label="msg( 'spring-loading' )"
				></cdx-progress-bar>
			</div>

			<template v-else-if="finished">
				<div class="ext-spring-done">
					<cdx-icon
						class="ext-spring-done__icon"
						:icon="icons.cdxIconSuccess"
						size="medium"
					></cdx-icon>
					<p class="ext-spring-done__body">
						{{ msg( 'spring-complete-body' ) }}
					</p>
					<ul v-if="notes.length" class="ext-spring-done__notes">
						<li v-for="( note, index ) in notes" :key="index">{{ note }}</li>
					</ul>
				</div>
			</template>

			<template v-else-if="step">
				<step-progress
					:position="position"
					:total="total"
					:icon="step.icon || ''"
				></step-progress>

				<cdx-message v-if="error" type="error" class="ext-spring-dialog__error">
					{{ error }}
				</cdx-message>

				<component
					:is="stepComponent"
					v-if="stepComponent"
					:key="step.id + ':' + ( language || '' )"
					:step="step"
					:answer="currentAnswer"
					:wizard="wizard"
					@update:answer="setAnswer"
				></component>

				<cdx-message v-else type="warning">
					{{ msg( 'spring-unsupported-step', step.id ) }}
				</cdx-message>
			</template>

			<cdx-message v-else-if="loaded && !configured" type="notice">
				{{ msg( 'spring-notconfigured' ) }}
			</cdx-message>

			<cdx-message v-else type="error">
				{{ error || msg( 'spring-error-load' ) }}
			</cdx-message>

			<template #footer>
				<div class="ext-spring-footer">
					<div class="ext-spring-footer__aside">
						<a
							v-if="helpUrl"
							class="ext-spring-footer__help"
							:href="helpUrl"
							target="_blank"
							rel="noopener"
						>
							{{ msg( 'spring-help' ) }}
						</a>

						<cdx-button
							v-if="showDismiss"
							weight="quiet"
							:disabled="busy"
							@click="dismiss"
						>
							{{ msg( 'spring-button-dismiss' ) }}
						</cdx-button>
					</div>

					<div class="ext-spring-footer__actions">
						<cdx-button
							v-if="showBack"
							:disabled="busy"
							@click="back"
						>
							{{ msg( 'spring-button-back' ) }}
						</cdx-button>

						<cdx-button
							v-if="showSkip"
							weight="quiet"
							:disabled="busy"
							@click="skip"
						>
							{{ msg( 'spring-button-skip' ) }}
						</cdx-button>

						<cdx-button
							action="progressive"
							weight="primary"
							:disabled="busy || loading"
							@click="advance"
						>
							{{ primaryLabel }}
						</cdx-button>
					</div>
				</div>
			</template>
		</cdx-dialog>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const {
	CdxButton,
	CdxDialog,
	CdxIcon,
	CdxMessage,
	CdxProgressBar,
	CdxSelect
} = require( './codex.js' );
const icons = require( './icons.json' );
const registry = require( './registry.js' );
const StepProgress = require( './StepProgress.vue' );

module.exports = exports = defineComponent( {
	name: 'SpringWizard',

	components: {
		CdxButton,
		CdxDialog,
		CdxIcon,
		CdxMessage,
		CdxProgressBar,
		CdxSelect,
		StepProgress
	},

	data() {
		const config = mw.config.get( 'wgSpringOnboarding' ) || {};

		return {
			config: config,
			icons: icons,
			api: new mw.Api(),
			open: false,
			loading: false,
			loaded: false,
			busy: false,
			error: '',
			wizard: null,
			flow: null,
			index: 0,
			answers: {},
			finished: false,
			notes: [],
			language: null,
			messageEpoch: 0
		};
	},

	computed: {
		isSpecial() {
			return !!this.config.special;
		},

		canReset() {
			return this.isSpecial && !!this.config.canreset;
		},

		/**
		 * @return {boolean}
		 */
		configured() {
			return !!( this.wizard && this.wizard.configured );
		},

		/**
		 * @return {Array}
		 */
		languages() {
			return ( this.wizard && this.wizard.languages ) || [];
		},

		/**
		 * @return {Array}
		 */
		languageOptions() {
			return this.languages.map( ( language ) => ( {
				value: language.code,
				label: language.name
			} ) );
		},

		flowDefinition() {
			if ( !this.wizard || !this.flow ) {
				return null;
			}

			return ( this.wizard.flows || [] ).find(
				( flow ) => flow.id === this.flow
			) || null;
		},

		/**
		 * @return {string[]}
		 */
		stepIds() {
			if ( !this.wizard ) {
				return [];
			}

			const flow = this.flowDefinition;
			const ids = [].concat(
				this.wizard.intro || [],
				flow ? ( flow.steps || [] ) : [],
				this.wizard.outro || []
			);

			return ids.filter( ( id, at ) => ids.indexOf( id ) === at );
		},

		step() {
			const id = this.stepIds[ this.index ];
			return id && this.wizard.steps[ id ] ? this.wizard.steps[ id ] : null;
		},

		stepComponent() {
			return this.step ? registry.get( this.step.component ) : null;
		},

		currentAnswer() {
			return this.step ? ( this.answers[ this.step.id ] || {} ) : {};
		},

		total() {
			return this.stepIds.length;
		},

		position() {
			return Math.min( this.index + 1, Math.max( this.total, 1 ) );
		},

		isLast() {
			return this.index >= this.total - 1;
		},

		showBack() {
			return !this.finished && !this.loading && this.index > 0;
		},

		showSkip() {
			return !this.finished && !this.loading && !!( this.step && this.step.optional );
		},

		showDismiss() {
			return !this.finished &&
				!!( this.wizard && this.wizard.allowdismiss ) &&
				!this.isSpecial;
		},

		helpUrl() {
			return this.wizard && this.wizard.helpurl ? this.wizard.helpurl : '';
		},

		dialogTitle() {
			if ( this.finished ) {
				return this.msg( 'spring-complete-heading' );
			}

			return this.step ? this.step.title : this.msg( 'spring-title' );
		},

		dialogSubtitle() {
			if ( this.finished || !this.step ) {
				return null;
			}

			return this.step.description || null;
		},

		primaryLabel() {
			if ( this.finished ) {
				return this.msg( 'spring-button-close' );
			}

			if ( this.isLast && this.loaded ) {
				return this.msg( 'spring-button-finish' );
			}

			if ( this.index === 0 && this.loaded ) {
				return this.msg( 'spring-button-start' );
			}

			return this.msg( 'spring-button-next' );
		}
	},

	mounted() {
		if ( this.config.autoopen ) {
			this.openWizard();
		}
	},

	methods: {
		openWizard() {
			this.open = true;

			if ( !this.loaded && !this.loading ) {
				this.load();
			}
		},

		/**
		 * @param {boolean} [keepAnswers]
		 */
		load( keepAnswers ) {
			this.loading = true;
			this.error = '';

			const params = {
				action: 'query',
				list: 'springwizard',
				formatversion: 2
			};

			if ( this.language ) {
				params.uselang = this.language;
			}

			const previous = keepAnswers ? this.answers : null;

			this.api.get( params ).then( ( data ) => {
				const wizard = data && data.query && data.query.springwizard;
				if ( !wizard || !wizard.steps ) {
					this.error = this.msg( 'spring-error-load' );
					return;
				}

				this.wizard = wizard;
				this.answers = this.buildAnswers( wizard, previous );
				this.language = wizard.language || this.language;

				if ( !keepAnswers ) {
					this.flow = this.initialFlow( wizard );
					this.index = this.initialIndex( wizard );
				}

				this.loaded = true;
			}, ( code, result ) => {
				this.error = this.apiError( code, result ) || this.msg( 'spring-error-load' );
			} ).always( () => {
				this.loading = false;
			} );
		},

		/**
		 * @param {string} key
		 * @param {...*} params
		 * @return {string}
		 */
		msg( key, ...params ) {
			// Referenced so Vue re-runs this after loadMessages().
			void this.messageEpoch;

			return mw.msg( key, ...params );
		},

		/**
		 * @param {string|null} code
		 */
		changeLanguage( code ) {
			if ( !code || code === this.language ) {
				return;
			}

			this.language = code;
			this.error = '';

			this.loadMessages( code ).always( () => {
				this.load( true );
			} );
		},

		/**
		 * @param {string} code
		 * @return {jQuery.Promise}
		 */
		loadMessages( code ) {
			const keys = Object.keys( mw.messages.get() ).filter(
				( key ) => key.indexOf( 'spring-' ) === 0
			);

			if ( !keys.length ) {
				return $.Deferred().resolve().promise();
			}

			return this.api.get( {
				action: 'query',
				meta: 'allmessages',
				ammessages: keys,
				amlang: code,
				formatversion: 2
			} ).then( ( data ) => {
				const messages = ( data && data.query && data.query.allmessages ) || [];
				const replacements = {};

				messages.forEach( ( message ) => {
					// An untranslated key comes back flagged rather than absent;
					// skipping it keeps ResourceLoader's English fallback.
					if ( message.name && !message.missing && typeof message.content === 'string' ) {
						replacements[ message.name ] = message.content;
					}
				} );

				mw.messages.set( replacements );
				this.messageEpoch++;
			}, ( code_ ) => {
				mw.log.warn( 'ext.spring.wizard could not load messages', code_ );
			} );
		},

		/**
		 * @param {Object} wizard
		 * @param {Object|null} [current]
		 * @return {Object}
		 */
		buildAnswers( wizard, current ) {
			const answers = {};

			Object.keys( wizard.steps ).forEach( ( id ) => {
				answers[ id ] = Object.assign( {}, wizard.steps[ id ].answer || {} );
			} );

			const saved = ( wizard.state && wizard.state.answers ) || {};
			Object.keys( saved ).forEach( ( id ) => {
				if ( answers[ id ] && saved[ id ] && typeof saved[ id ] === 'object' ) {
					Object.assign( answers[ id ], saved[ id ] );
				}
			} );

			Object.keys( current || {} ).forEach( ( id ) => {
				if ( answers[ id ] && current[ id ] && typeof current[ id ] === 'object' ) {
					Object.assign( answers[ id ], current[ id ] );
				}
			} );

			return answers;
		},

		/**
		 * @param {Object} wizard
		 * @return {string|null}
		 */
		initialFlow( wizard ) {
			const flows = wizard.flows || [];
			const saved = wizard.state && wizard.state.flow;

			if ( saved && flows.some( ( flow ) => flow.id === saved ) ) {
				return saved;
			}

			return flows.length === 1 ? flows[ 0 ].id : null;
		},

		/**
		 * @param {Object} wizard
		 * @return {number}
		 */
		initialIndex( wizard ) {
			const saved = wizard.state && wizard.state.step;
			const at = saved ? this.stepIds.indexOf( saved ) : -1;

			return at > 0 ? at : 0;
		},

		/**
		 * @param {Object} answer
		 */
		setAnswer( answer ) {
			if ( !this.step ) {
				return;
			}

			this.answers[ this.step.id ] = answer;

			if ( answer && Object.prototype.hasOwnProperty.call( answer, 'flow' ) ) {
				this.flow = answer.flow || null;

				if ( this.index > this.total - 1 ) {
					this.index = Math.max( this.total - 1, 0 );
				}
			}
		},

		advance() {
			if ( this.finished ) {
				this.close();
				return;
			}

			if ( !this.loaded ) {
				return;
			}

			if ( !this.isAnswered() ) {
				this.error = this.msg( 'spring-error-required' );
				return;
			}

			this.error = '';

			if ( this.isLast ) {
				this.complete();
				return;
			}

			this.index++;
			this.saveProgress();
		},

		back() {
			if ( this.index > 0 ) {
				this.index--;
				this.error = '';
			}
		},

		skip() {
			if ( this.isLast ) {
				this.complete();
				return;
			}

			this.error = '';
			this.index++;
			this.saveProgress();
		},

		/**
		 * @return {boolean}
		 */
		isAnswered() {
			if ( !this.step || !this.step.required ) {
				return true;
			}

			const answer = this.currentAnswer;

			return Object.keys( answer ).some( ( key ) => {
				const value = answer[ key ];

				if ( Array.isArray( value ) ) {
					return value.length > 0;
				}

				return value !== null && value !== undefined && value !== '';
			} );
		},

		/** Best effort, so a failure is logged rather than shown. */
		saveProgress() {
			if ( !this.loaded || this.finished ) {
				return;
			}

			this.api.postWithToken( 'csrf', {
				action: 'springonboarding',
				springaction: 'save',
				flow: this.flow || '',
				step: this.step ? this.step.id : '',
				answers: JSON.stringify( this.answers ),
				formatversion: 2
			} ).fail( ( code ) => {
				mw.log.warn( 'ext.spring.wizard could not save progress', code );
			} );
		},

		complete() {
			this.busy = true;
			this.error = '';

			this.api.postWithToken( 'csrf', {
				action: 'springonboarding',
				springaction: 'complete',
				flow: this.flow || '',
				answers: JSON.stringify( this.answers ),
				reason: this.msg( 'spring-reason' ),
				formatversion: 2
			} ).then( ( data ) => {
				this.finished = true;
				this.notes = ( data.springonboarding && data.springonboarding.notes ) || [];
			}, ( code, result ) => {
				this.error = this.apiError( code, result ) || this.msg( 'spring-error-save' );
			} ).always( () => {
				this.busy = false;
			} );
		},

		dismiss() {
			this.busy = true;

			this.api.postWithToken( 'csrf', {
				action: 'springonboarding',
				springaction: 'dismiss',
				formatversion: 2
			} ).then( () => {
				this.open = false;
			}, ( code, result ) => {
				this.error = this.apiError( code, result ) || this.msg( 'spring-error-save' );
			} ).always( () => {
				this.busy = false;
			} );
		},

		reset() {
			this.busy = true;

			this.api.postWithToken( 'csrf', {
				action: 'springonboarding',
				springaction: 'reset',
				formatversion: 2
			} ).then( () => {
				window.location.reload();
			}, ( code, result ) => {
				this.error = this.apiError( code, result ) || this.msg( 'spring-error-save' );
				this.busy = false;
			} );
		},

		close() {
			this.open = false;
		},

		/**
		 * @param {boolean} open
		 */
		onToggle( open ) {
			if ( open ) {
				return;
			}

			if ( this.finished ) {
				window.location.reload();
				return;
			}

			this.saveProgress();
		},

		/**
		 * @param {string} code
		 * @param {Object} result
		 * @return {string}
		 */
		apiError( code, result ) {
			if ( result && result.error && result.error.info ) {
				return result.error.info;
			}

			return '';
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring {
	&__launcher {
		display: flex;
		align-items: center;
		gap: @spacing-50;
		margin-bottom: @spacing-150;
	}
}

.ext-spring-dialog {
	&__loading {
		padding: @spacing-200 0;
	}

	&__error {
		margin-bottom: @spacing-100;
	}

	&__language {
		display: flex;
		align-items: center;
		justify-content: flex-end;
		gap: @spacing-25;
		margin-bottom: @spacing-100;
	}

	&__language-icon {
		color: @color-subtle;
	}

	&__language-select {
		min-width: @size-1600;
	}
}

.ext-spring-footer {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: @spacing-50;
	flex-wrap: wrap;

	&__aside,
	&__actions {
		display: flex;
		align-items: center;
		gap: @spacing-50;
	}

	&__help {
		font-size: @font-size-small;
	}
}

.ext-spring-done {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: @spacing-75;
	padding: @spacing-100 0;
	text-align: center;

	&__icon {
		color: @color-progressive;
	}

	&__body {
		margin: 0;
	}

	&__notes {
		align-self: stretch;
		margin: 0;
		padding: @spacing-75;
		border-radius: @border-radius-base;
		background-color: @background-color-neutral-subtle;
		color: @color-subtle;
		font-size: @font-size-small;
		text-align: start;
	}
}
</style>
