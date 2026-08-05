<template>
	<div
		class="ext-spring-choice"
		:class="{
			'ext-spring-choice--selected': isSelected,
			'ext-spring-choice--disabled': disabled
		}"
	>
		<cdx-radio
			:model-value="modelValue"
			:input-value="option.value"
			:name="name"
			:disabled="disabled"
			@update:model-value="$emit( 'update:modelValue', $event )"
		>
			<span class="ext-spring-choice__heading">
				<cdx-icon
					v-if="iconPath"
					class="ext-spring-choice__icon"
					:icon="iconPath"
				></cdx-icon>
				<span class="ext-spring-choice__label">{{ option.label }}</span>
			</span>

			<template v-if="hasDetail" #description>
				<span v-if="option.description" class="ext-spring-choice__description">
					{{ option.description }}
				</span>

				<span
					v-if="option.bullets && option.bullets.length"
					class="ext-spring-choice__bullets"
				>
					<span
						v-for="( bullet, index ) in option.bullets"
						:key="index"
						class="ext-spring-choice__bullet"
					>
						<cdx-icon :icon="icons.cdxIconCheck" size="small"></cdx-icon>
						{{ bullet }}
					</span>
				</span>
			</template>
		</cdx-radio>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxIcon, CdxRadio } = require( './codex.js' );
const icons = require( './icons.json' );

module.exports = exports = defineComponent( {
	name: 'SpringChoiceCard',

	components: {
		CdxIcon,
		CdxRadio
	},

	props: {
		/** { value, label, description, icon, bullets } */
		option: {
			type: Object,
			required: true
		},
		modelValue: {
			type: String,
			default: null
		},
		name: {
			type: String,
			required: true
		},
		disabled: {
			type: Boolean,
			default: false
		}
	},

	emits: [ 'update:modelValue' ],

	data() {
		return {
			icons: icons
		};
	},

	computed: {
		isSelected() {
			return this.modelValue === this.option.value;
		},

		/**
		 * @return {Object|null}
		 */
		iconPath() {
			const name = this.option.icon;
			return name && this.icons[ name ] ? this.icons[ name ] : null;
		},

		hasDetail() {
			return !!this.option.description ||
				!!( this.option.bullets && this.option.bullets.length );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-choice {
	padding: @spacing-75;
	border: @border-base;
	border-radius: @border-radius-base;
	background-color: @background-color-base;
	transition-duration: @transition-duration-base;
	transition-property: background-color, border-color;

	&:hover {
		border-color: @border-color-progressive;
	}

	&--selected {
		border-color: @border-color-progressive;
		background-color: @background-color-progressive-subtle;
	}

	&--disabled {
		background-color: @background-color-interactive-subtle;

		&:hover {
			border-color: @border-color-base;
		}
	}

	&__heading {
		display: flex;
		align-items: center;
		gap: @spacing-50;
	}

	&__label {
		color: @color-emphasized;
		font-weight: @font-weight-bold;
	}

	&__description {
		display: block;
		line-height: @line-height-medium;
	}

	&__bullets {
		display: flex;
		flex-direction: column;
		gap: @spacing-25;
		margin-top: @spacing-50;
	}

	&__bullet {
		display: flex;
		align-items: center;
		gap: @spacing-25;
	}
}
</style>
