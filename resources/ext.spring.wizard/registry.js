/**
 * Step components, keyed by the name the server reports. A farm adds its own through
 * mw.spring.registerStep(); a step with no component is shown as unsupported rather
 * than stopping the run.
 */
const { reactive } = require( 'vue' );

const components = reactive( {
	'spring-catalogue-step': require( './steps/CatalogueStep.vue' ),
	'spring-compass-step': require( './steps/CompassStep.vue' ),
	'spring-import-step': require( './steps/ImportStep.vue' ),
	'spring-nextsteps-step': require( './steps/NextStepsStep.vue' ),
	'spring-preset-step': require( './steps/PresetStep.vue' ),
	'spring-route-step': require( './steps/RouteStep.vue' ),
	'spring-settings-step': require( './steps/SettingsStep.vue' ),
	'spring-share-step': require( './steps/ShareStep.vue' ),
	'spring-styling-step': require( './steps/StylingStep.vue' ),
	'spring-template-step': require( './steps/TemplateStep.vue' ),
	'spring-welcome-step': require( './steps/WelcomeStep.vue' )
} );

module.exports = exports = {
	/**
	 * @param {string} name
	 * @return {Object|null}
	 */
	get: function ( name ) {
		return Object.prototype.hasOwnProperty.call( components, name ) ?
			components[ name ] :
			null;
	},

	/**
	 * @param {string} name
	 * @param {Object} component
	 */
	register: function ( name, component ) {
		components[ name ] = component;
	}
};
