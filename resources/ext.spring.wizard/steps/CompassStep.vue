<template>
	<div class="ext-spring-compass">
		<div class="ext-spring-compass__toggle">
			<cdx-checkbox
				:model-value="visible"
				@update:model-value="setVisible"
			>
				{{ $i18n( 'spring-compass-visible' ).text() }}

				<template #description>
					{{ $i18n( 'spring-compass-visible-help' ).text() }}
				</template>
			</cdx-checkbox>
		</div>

		<template v-if="step.descriptions && visible">
			<cdx-field :status="status( 'description' )" :messages="messages( 'description' )">
				<template #label>
					{{ $i18n( 'spring-compass-description' ).text() }}
				</template>

				<template #help-text>
					{{ $i18n( 'spring-compass-description-help' ).text() }}
				</template>

				<cdx-text-input
					:model-value="value( 'description' )"
					:maxlength="maxlength( 'description' )"
					@update:model-value="set( 'description', $event )"
				></cdx-text-input>
			</cdx-field>

			<cdx-field
				:status="status( 'extendedDescription' )"
				:messages="messages( 'extendedDescription' )"
			>
				<template #label>
					{{ $i18n( 'spring-compass-extended' ).text() }}
				</template>

				<template #help-text>
					{{ $i18n( 'spring-compass-extended-help' ).text() }}
				</template>

				<cdx-text-area
					:model-value="value( 'extendedDescription' )"
					:maxlength="maxlength( 'extendedDescription' )"
					:rows="6"
					@update:model-value="set( 'extendedDescription', $event )"
				></cdx-text-area>
			</cdx-field>

			<cdx-field :status="thumbnailStatus" :messages="thumbnailMessages">
				<template #label>
					{{ $i18n( 'spring-compass-thumbnail' ).text() }}
				</template>

				<template #help-text>
					{{ $i18n( 'spring-compass-thumbnail-help' ).text() }}
				</template>

				<cdx-text-input
					:model-value="value( 'thumbnail' )"
					input-type="url"
					:maxlength="maxlength( 'thumbnail' )"
					@update:model-value="set( 'thumbnail', $event )"
				></cdx-text-input>
			</cdx-field>

			<div v-if="preview" class="ext-spring-compass__preview">
				<img
					class="ext-spring-compass__thumbnail"
					:src="preview"
					:alt="$i18n( 'spring-compass-preview' ).text()"
					@error="failed = true"
				>
			</div>
		</template>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxCheckbox, CdxField, CdxTextArea, CdxTextInput } = require( '../codex.js' );

/**
 * A thumbnail is rendered straight into an image element, so only an absolute
 * http(s) address is offered as a preview. The server checks the same thing.
 *
 * @param {string} url
 * @return {boolean}
 */
function isValidThumbnail( url ) {
	return /^https?:\/\/[^\s/]+/i.test( url );
}

module.exports = exports = defineComponent( {
	name: 'SpringCompassStep',

	components: {
		CdxCheckbox,
		CdxField,
		CdxTextArea,
		CdxTextInput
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
			failed: false
		};
	},

	computed: {
		/**
		 * @return {boolean}
		 */
		visible() {
			return this.answer.visible === true;
		},

		/**
		 * @return {string}
		 */
		thumbnail() {
			return this.value( 'thumbnail' );
		},

		/**
		 * @return {string}
		 */
		preview() {
			if ( this.failed || !isValidThumbnail( this.thumbnail ) ) {
				return '';
			}

			return this.thumbnail;
		},

		/**
		 * @return {string}
		 */
		thumbnailStatus() {
			return this.thumbnail && !isValidThumbnail( this.thumbnail ) ? 'error' : 'default';
		},

		/**
		 * @return {Object}
		 */
		thumbnailMessages() {
			return { error: this.$i18n( 'spring-compass-error-thumbnail' ).text() };
		}
	},

	methods: {
		/**
		 * @param {string} name
		 * @return {string}
		 */
		value( name ) {
			const current = this.answer[ name ];
			return typeof current === 'string' ? current : '';
		},

		/**
		 * @param {string} name
		 * @return {number|undefined}
		 */
		maxlength( name ) {
			const limits = this.step.maxlength || {};
			return typeof limits[ name ] === 'number' ? limits[ name ] : undefined;
		},

		/**
		 * @param {string} name
		 * @return {string}
		 */
		status( name ) {
			const limit = this.maxlength( name );
			return limit && this.value( name ).length > limit ? 'error' : 'default';
		},

		/**
		 * @param {string} name
		 * @return {Object}
		 */
		messages( name ) {
			return {
				error: this.$i18n(
					'spring-compass-error-toolong', this.maxlength( name ) || 0
				).text()
			};
		},

		/**
		 * @param {boolean} value
		 */
		setVisible( value ) {
			this.$emit(
				'update:answer',
				Object.assign( {}, this.answer, { visible: value === true } )
			);
		},

		/**
		 * @param {string} name
		 * @param {string|null} value
		 */
		set( name, value ) {
			if ( name === 'thumbnail' ) {
				this.failed = false;
			}

			const answer = Object.assign( {}, this.answer );
			answer[ name ] = value === null ? '' : value;

			this.$emit( 'update:answer', answer );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-compass {
	display: flex;
	flex-direction: column;
	gap: @spacing-75;

	&__toggle {
		padding: @spacing-25 0;
	}

	&__preview {
		display: flex;
		justify-content: center;
		padding: @spacing-50;
		border: @border-base;
		border-radius: @border-radius-base;
		background-color: @background-color-neutral-subtle;
	}

	&__thumbnail {
		max-width: 100%;
		max-height: @size-1600;
		object-fit: contain;
	}
}
</style>
