<template>
	<div class="ext-spring-styling">
		<cdx-field
			v-for="field in step.fields"
			:key="field.name"
			class="ext-spring-styling__field"
		>
			<template #label>
				{{ field.label }}
			</template>

			<template v-if="field.help" #help-text>
				{{ field.help }}
			</template>

			<cdx-select
				v-if="field.type === 'skin'"
				:selected="value( field )"
				:menu-items="field.options || []"
				@update:selected="set( field, $event )"
			></cdx-select>

			<div v-else class="ext-spring-styling__input">
				<cdx-text-input
					:model-value="value( field )"
					:input-type="field.type === 'url' ? 'url' : 'text'"
					:placeholder="field.placeholder || ''"
					@update:model-value="set( field, $event )"
				></cdx-text-input>

				<div v-if="field.preview && value( field )" class="ext-spring-styling__preview">
					<img
						class="ext-spring-styling__image"
						:src="value( field )"
						:alt="$i18n( 'spring-styling-preview' ).text()"
					>
				</div>
			</div>
		</cdx-field>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxField, CdxSelect, CdxTextInput } = require( '../codex.js' );

module.exports = exports = defineComponent( {
	name: 'SpringStylingStep',

	components: {
		CdxField,
		CdxSelect,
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

	methods: {
		/**
		 * @param {Object} field
		 * @return {string}
		 */
		value( field ) {
			const current = this.answer[ field.name ];
			return typeof current === 'string' ? current : '';
		},

		/**
		 * @param {Object} field
		 * @param {string} value
		 */
		set( field, value ) {
			const answer = Object.assign( {}, this.answer );
			answer[ field.name ] = value === null ? '' : value;

			this.$emit( 'update:answer', answer );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-styling {
	display: flex;
	flex-direction: column;
	gap: @spacing-75;

	&__input {
		display: flex;
		flex-direction: column;
		gap: @spacing-50;
	}

	&__preview {
		display: flex;
		align-items: center;
		justify-content: center;
		padding: @spacing-50;
		border: @border-base;
		border-radius: @border-radius-base;
		background-color: @background-color-neutral-subtle;
	}

	&__image {
		max-width: 100%;
		max-height: @size-800;
	}
}
</style>
