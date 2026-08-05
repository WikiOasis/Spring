const Vue = require( 'vue' );
const Wizard = require( './Wizard.vue' );
const registry = require( './registry.js' );

mw.spring = mw.spring || {};
mw.spring.registerStep = registry.register;

function mount() {
	let container = document.getElementById( 'ext-spring-app' );

	if ( !container ) {
		container = document.createElement( 'div' );
		container.id = 'ext-spring-app';
		container.className = 'ext-spring-app';
		document.body.appendChild( container );
	}

	try {
		Vue.createMwApp( Wizard ).mount( container );
	} catch ( error ) {
		mw.log.error( 'ext.spring.wizard failed to mount', error );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount, { once: true } );
} else {
	mount();
}
