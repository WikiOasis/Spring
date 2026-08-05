<template>
	<div class="ext-spring-share">
		<cdx-field class="ext-spring-share__field">
			<template #label>
				{{ $i18n( 'spring-share-copy-label' ).text() }}
			</template>

			<cdx-text-area
				v-model="message"
				class="ext-spring-share__message"
				:autosize="true"
			></cdx-text-area>
		</cdx-field>

		<div class="ext-spring-share__actions">
			<cdx-button @click="copy">
				<cdx-icon :icon="copied ? icons.cdxIconCheck : icons.cdxIconCopy"></cdx-icon>
				{{ copied ? $i18n( 'spring-button-copied' ).text() : $i18n( 'spring-button-copy' ).text() }}
			</cdx-button>
		</div>

		<div v-if="step.platforms && step.platforms.length" class="ext-spring-share__platforms">
			<a
				v-for="platform in step.platforms"
				:key="platform.id"
				class="ext-spring-share__platform"
				:href="platform.url"
				target="_blank"
				rel="noopener"
			>
				<cdx-icon
					:icon="iconFor( platform )"
					size="small"
				></cdx-icon>
				{{ platform.label }}
			</a>
		</div>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxButton, CdxField, CdxIcon, CdxTextArea } = require( '../codex.js' );
const icons = require( '../icons.json' );

// How long the copy button stays confirmed, in milliseconds.
const CONFIRM = 3000;

module.exports = exports = defineComponent( {
	name: 'SpringShareStep',

	components: {
		CdxButton,
		CdxField,
		CdxIcon,
		CdxTextArea
	},

	props: {
		step: {
			type: Object,
			required: true
		},
		answer: {
			type: Object,
			default: () => ( {} )
		},
		wizard: {
			type: Object,
			default: null
		}
	},

	emits: [ 'update:answer' ],

	data() {
		return {
			icons: icons,
			copied: false,
			timer: null
		};
	},

	computed: {
		message: {
			get() {
				const edited = this.answer.text;
				return typeof edited === 'string' ? edited : ( this.step.text || '' );
			},
			set( value ) {
				this.$emit( 'update:answer', Object.assign( {}, this.answer, { text: value } ) );
			}
		}
	},

	unmounted() {
		if ( this.timer ) {
			clearTimeout( this.timer );
		}
	},

	methods: {
		/**
		 * @param {Object} platform
		 * @return {Object}
		 */
		iconFor( platform ) {
			return platform.icon && this.icons[ platform.icon ] ?
				this.icons[ platform.icon ] :
				this.icons.cdxIconShare;
		},

		copy() {
			const done = () => {
				this.copied = true;
				this.timer = setTimeout( () => {
					this.copied = false;
				}, CONFIRM );
			};

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( this.message ).then( done, ( error ) => {
					mw.log.warn( 'ext.spring.wizard could not copy', error );
				} );
				return;
			}

			const field = this.$el.querySelector( 'textarea' );
			if ( field ) {
				field.select();
			}
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-share {
	display: flex;
	flex-direction: column;
	gap: @spacing-75;

	&__actions {
		display: flex;
		gap: @spacing-50;
	}

	&__platforms {
		display: flex;
		flex-wrap: wrap;
		gap: @spacing-50;
	}

	&__platform {
		display: inline-flex;
		align-items: center;
		gap: @spacing-25;
		padding: @spacing-25 @spacing-50;
		border: @border-base;
		border-radius: @border-radius-base;
		text-decoration: none;

		&:hover {
			background-color: @background-color-interactive-subtle;
			text-decoration: none;
		}
	}
}
</style>
