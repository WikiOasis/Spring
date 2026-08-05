<template>
	<div class="ext-spring-next">
		<ul class="ext-spring-next__list">
			<li
				v-for="item in step.items"
				:key="item.id"
				class="ext-spring-next__item"
			>
				<a
					class="ext-spring-next__link"
					:href="item.url"
					target="_blank"
					rel="noopener"
				>
					<cdx-icon
						v-if="item.icon && icons[ item.icon ]"
						class="ext-spring-next__icon"
						:icon="icons[ item.icon ]"
					></cdx-icon>

					<span class="ext-spring-next__text">
						<span class="ext-spring-next__label">{{ item.label }}</span>
						<span
							v-if="item.description"
							class="ext-spring-next__description"
						>{{ item.description }}</span>
					</span>

					<cdx-icon
						class="ext-spring-next__chevron"
						:icon="icons.cdxIconNext"
					></cdx-icon>
				</a>
			</li>
		</ul>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxIcon } = require( '../codex.js' );
const icons = require( '../icons.json' );

module.exports = exports = defineComponent( {
	name: 'SpringNextStepsStep',

	components: {
		CdxIcon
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

	data() {
		return {
			icons: icons
		};
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-next {
	&__list {
		margin: 0;
		padding: 0;
		list-style: none;
		border: @border-base;
		border-radius: @border-radius-base;
		overflow: hidden;
	}

	&__item + &__item {
		border-top: @border-base;
	}

	&__link {
		display: flex;
		align-items: center;
		gap: @spacing-75;
		padding: @spacing-75 @spacing-100;
		color: @color-base;
		text-decoration: none;

		&:hover {
			background-color: @background-color-interactive-subtle;
			text-decoration: none;
		}

		&:focus-visible {
			outline: @outline-base--focus;
			outline-offset: -@border-width-thick;
		}
	}

	&__icon {
		flex-shrink: 0;
		color: @color-progressive;
	}

	&__text {
		display: flex;
		flex-direction: column;
		gap: @spacing-12;
		flex-grow: 1;
		min-width: 0;
	}

	&__label {
		font-weight: @font-weight-bold;
	}

	&__description {
		color: @color-subtle;
		font-size: @font-size-small;
	}

	&__chevron {
		flex-shrink: 0;
		color: @color-placeholder;
	}
}
</style>
