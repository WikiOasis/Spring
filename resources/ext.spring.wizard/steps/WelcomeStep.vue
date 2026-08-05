<template>
	<div class="ext-spring-welcome">
		<!--
			Parsed wikitext, so it has to go in as HTML. The message behind it can be
			rewritten by anyone with 'editinterface', and it is the message parser that
			makes that safe: see WelcomeStep::parseBody(), which is the only thing
			allowed to produce this string. Nothing else may be given to v-html here.
		-->
		<!-- eslint-disable-next-line vue/no-v-html -->
		<div v-if="step.body" class="ext-spring-welcome__body" v-html="step.body"></div>

		<p v-if="step.sitename" class="ext-spring-welcome__sitename">
			{{ step.sitename }}
		</p>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );

module.exports = exports = defineComponent( {
	name: 'SpringWelcomeStep',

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

	emits: [ 'update:answer' ]
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-welcome {
	&__body {
		line-height: @line-height-medium;

		p:first-child {
			margin-top: 0;
		}

		p:last-child {
			margin-bottom: 0;
		}
	}

	&__sitename {
		margin: @spacing-75 0 0;
		color: @color-emphasized;
		font-weight: @font-weight-bold;
	}
}
</style>
