<template>
	<div class="ext-spring-choices">
		<choice-card
			v-for="option in step.options"
			:key="option.value"
			:option="option"
			:model-value="selected"
			:name="groupName"
			@update:model-value="select"
		></choice-card>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const ChoiceCard = require( '../ChoiceCard.vue' );

module.exports = exports = defineComponent( {
	name: 'SpringPresetStep',

	components: {
		ChoiceCard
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

	computed: {
		selected() {
			return this.answer.preset || null;
		},

		groupName() {
			return 'spring-preset-' + this.step.id;
		}
	},

	methods: {
		/**
		 * @param {string} value
		 */
		select( value ) {
			this.$emit( 'update:answer', Object.assign( {}, this.answer, { preset: value } ) );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-choices {
	display: flex;
	flex-direction: column;
	gap: @spacing-50;
}
</style>
