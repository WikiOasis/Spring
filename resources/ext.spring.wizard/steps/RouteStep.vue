<template>
	<div class="ext-spring-choices">
		<choice-card
			v-for="route in routes"
			:key="route.value"
			:option="route"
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
	name: 'SpringRouteStep',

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
		routes() {
			const flows = ( this.wizard && this.wizard.flows ) || [];

			return flows.map( ( flow ) => ( {
				value: flow.id,
				label: flow.label,
				description: flow.description,
				icon: flow.icon
			} ) );
		},

		selected() {
			return this.answer.flow || null;
		},

		groupName() {
			return 'spring-route-' + this.step.id;
		}
	},

	methods: {
		/**
		 * @param {string} value
		 */
		select( value ) {
			this.$emit( 'update:answer', Object.assign( {}, this.answer, { flow: value } ) );
		}
	}
} );
</script>
