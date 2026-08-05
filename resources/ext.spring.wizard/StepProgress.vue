<template>
	<div class="ext-spring-progress">
		<p class="ext-spring-progress__label">
			<cdx-icon
				v-if="iconPath"
				class="ext-spring-progress__icon"
				:icon="iconPath"
				size="small"
			></cdx-icon>
			{{ $i18n( 'spring-progress', position, total ).text() }}
		</p>
		<div class="ext-spring-progress__track" aria-hidden="true">
			<span
				v-for="step in total"
				:key="step"
				class="ext-spring-progress__dot"
				:class="{
					'ext-spring-progress__dot--done': step < position,
					'ext-spring-progress__dot--current': step === position
				}"
			></span>
		</div>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxIcon } = require( './codex.js' );
const icons = require( './icons.json' );

module.exports = exports = defineComponent( {
	name: 'SpringStepProgress',

	components: {
		CdxIcon
	},

	props: {
		position: {
			type: Number,
			required: true
		},
		total: {
			type: Number,
			required: true
		},
		/** A Codex icon name, e.g. 'cdxIconLock'. */
		icon: {
			type: String,
			default: ''
		}
	},

	computed: {
		/**
		 * @return {Object|null}
		 */
		iconPath() {
			return this.icon && icons[ this.icon ] ? icons[ this.icon ] : null;
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-progress {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: @spacing-50;
	margin-bottom: @spacing-100;

	&__label {
		display: flex;
		align-items: center;
		gap: @spacing-25;
		margin: 0;
		color: @color-subtle;
		font-size: @font-size-small;
	}

	&__icon {
		color: @color-progressive;
	}

	&__track {
		display: flex;
		gap: @spacing-25;
	}

	&__dot {
		width: @size-50;
		height: @size-50;
		border-radius: @border-radius-circle;
		background-color: @background-color-interactive;

		&--done {
			background-color: @background-color-progressive-subtle;
		}

		&--current {
			background-color: @background-color-progressive;
		}
	}
}
</style>
