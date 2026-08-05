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
	name: 'SpringTemplateStep',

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
			return this.answer.template || null;
		},

		groupName() {
			return 'spring-template-' + this.step.id;
		}
	},

	methods: {
		/**
		 * @param {string} value
		 */
		select( value ) {
			this.$emit( 'update:answer', Object.assign( {}, this.answer, { template: value } ) );
		}
	}
} );
</script>
