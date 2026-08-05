<template>
	<div
		class="ext-spring-item"
		:class="{ 'ext-spring-item--disabled': disabled }"
	>
		<cdx-checkbox
			class="ext-spring-item__checkbox"
			:model-value="selected"
			:input-value="item.key"
			:disabled="disabled"
			@update:model-value="$emit( 'update:selected', $event )"
		>
			{{ item.name }}
			<template v-if="item.description || warning" #description>
				<span v-if="item.description">{{ item.description }}</span>
				<span v-if="warning" class="ext-spring-item__warning">{{ warning }}</span>
			</template>
		</cdx-checkbox>

		<div class="ext-spring-item__meta">
			<cdx-info-chip v-if="warning" status="warning">
				{{ $i18n( 'spring-catalogue-attention' ).text() }}
			</cdx-info-chip>
			<cdx-info-chip v-else-if="item.enabled" status="success">
				{{ $i18n( 'spring-catalogue-enabled' ).text() }}
			</cdx-info-chip>
			<cdx-info-chip v-else-if="!item.available" status="warning">
				{{ $i18n( 'spring-catalogue-unavailable' ).text() }}
			</cdx-info-chip>
			<cdx-info-chip v-else-if="isDefault">
				{{ $i18n( 'spring-catalogue-farmdefault' ).text() }}
			</cdx-info-chip>

			<!-- Outside the checkbox, so following the link does not toggle it. -->
			<a
				v-if="item.url"
				class="ext-spring-item__link"
				:href="item.url"
				target="_blank"
				rel="noopener"
				:title="item.name"
			>
				<cdx-icon
					:icon="icons.cdxIconLinkExternal"
					size="small"
					:icon-label="item.name"
				></cdx-icon>
			</a>
		</div>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxCheckbox, CdxIcon, CdxInfoChip } = require( '../codex.js' );
const icons = require( '../icons.json' );

module.exports = exports = defineComponent( {
	name: 'SpringCatalogueRow',

	components: {
		CdxCheckbox,
		CdxIcon,
		CdxInfoChip
	},

	props: {
		item: {
			type: Object,
			required: true
		},
		/** The whole selection, shared across every row in the step. */
		selected: {
			type: Array,
			required: true
		},
		disabled: {
			type: Boolean,
			default: false
		},
		warning: {
			type: String,
			default: ''
		},
		isDefault: {
			type: Boolean,
			default: false
		}
	},

	emits: [ 'update:selected' ],

	data() {
		return {
			icons: icons
		};
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-item {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: @spacing-50;
	padding: @spacing-50;
	border-radius: @border-radius-base;

	&:hover {
		background-color: @background-color-interactive-subtle;
	}

	&--disabled:hover {
		background-color: transparent;
	}

	&__checkbox {
		flex: 1 1 auto;
		min-width: 0;
	}

	&__meta {
		display: flex;
		align-items: center;
		gap: @spacing-25;
		flex-shrink: 0;
	}

	&__link {
		display: inline-flex;
		align-items: center;
	}

	&__warning {
		display: block;
		color: @color-warning;
	}
}
</style>
