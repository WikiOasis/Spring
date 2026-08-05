<template>
	<div class="ext-spring-import">
		<cdx-message
			v-if="selected.length"
			type="notice"
			class="ext-spring-import__notice"
			:inline="false"
		>
			{{ $i18n( 'spring-import-queued', selected.length ).text() }}
		</cdx-message>

		<div class="ext-spring-import__list">
			<cdx-checkbox
				v-for="item in step.items"
				:key="item.key"
				class="ext-spring-import__item"
				:model-value="selected"
				:input-value="item.key"
				@update:model-value="onSelection"
			>
				{{ item.label }}

				<template v-if="item.description" #description>
					{{ item.description }}
				</template>
			</cdx-checkbox>
		</div>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxCheckbox, CdxMessage } = require( '../codex.js' );

module.exports = exports = defineComponent( {
	name: 'SpringImportStep',

	components: {
		CdxCheckbox,
		CdxMessage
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
		/**
		 * @return {string[]}
		 */
		selected() {
			return Array.isArray( this.answer.items ) ? this.answer.items : [];
		}
	},

	methods: {
		/**
		 * @param {string[]} items
		 */
		onSelection( items ) {
			const next = Array.isArray( items ) ? items.slice() : [];

			if ( this.step.multiple === false && next.length > 1 ) {
				next.splice( 0, next.length - 1 );
			}

			this.$emit( 'update:answer', Object.assign( {}, this.answer, { items: next } ) );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-import {
	display: flex;
	flex-direction: column;
	gap: @spacing-75;

	&__list {
		display: flex;
		flex-direction: column;
		gap: @spacing-50;
	}
}
</style>
