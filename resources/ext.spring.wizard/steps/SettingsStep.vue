<template>
	<div class="ext-spring-settings">
		<template v-for="field in step.fields" :key="field.name">
			<div v-if="field.type === 'check'" class="ext-spring-settings__toggle">
				<cdx-checkbox
					:model-value="checked( field )"
					@update:model-value="set( field, $event )"
				>
					{{ field.label }}

					<template v-if="field.help" #description>
						{{ field.help }}
					</template>
				</cdx-checkbox>
			</div>

			<cdx-field v-else class="ext-spring-settings__field">
				<template #label>
					{{ field.label }}
				</template>

				<template v-if="field.help" #help-text>
					{{ field.help }}
				</template>

				<cdx-select
					v-if="field.type === 'list'"
					:selected="value( field )"
					:menu-items="field.options || []"
					@update:selected="set( field, $event )"
				></cdx-select>

				<cdx-text-input
					v-else
					:model-value="value( field )"
					:input-type="inputType( field )"
					@update:model-value="set( field, $event )"
				></cdx-text-input>
			</cdx-field>
		</template>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxCheckbox, CdxField, CdxSelect, CdxTextInput } = require( '../codex.js' );

module.exports = exports = defineComponent( {
	name: 'SpringSettingsStep',

	components: {
		CdxCheckbox,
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
		 * @return {boolean}
		 */
		checked( field ) {
			return this.answer[ field.name ] === true;
		},

		/**
		 * @param {Object} field
		 * @return {string}
		 */
		value( field ) {
			const current = this.answer[ field.name ];

			if ( current === null || current === undefined ) {
				return '';
			}

			return typeof current === 'string' ? current : String( current );
		},

		/**
		 * @param {Object} field
		 * @return {string}
		 */
		inputType( field ) {
			if ( field.type === 'url' ) {
				return 'url';
			}

			return field.type === 'integer' ? 'number' : 'text';
		},

		/**
		 * @param {Object} field
		 * @param {string|boolean|null} value
		 */
		set( field, value ) {
			const answer = Object.assign( {}, this.answer );

			if ( field.type === 'check' ) {
				answer[ field.name ] = value === true;
			} else if ( field.type === 'integer' ) {
				// A number, not a digit string, so the server's comparison against
				// the current value does not trip over '1' not being 1.
				answer[ field.name ] = value === '' || value === null ?
					0 :
					Number.parseInt( value, 10 ) || 0;
			} else {
				answer[ field.name ] = value === null ? '' : value;
			}

			this.$emit( 'update:answer', answer );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-settings {
	display: flex;
	flex-direction: column;
	gap: @spacing-75;

	&__toggle {
		padding: @spacing-25 0;
	}
}
</style>
