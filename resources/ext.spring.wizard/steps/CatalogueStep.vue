<template>
	<div class="ext-spring-catalogue">
		<p class="ext-spring-catalogue__count">
			{{ $i18n( 'spring-catalogue-selected', selected.length ).text() }}
		</p>

		<cdx-message v-if="problems.length" type="warning" class="ext-spring-catalogue__problems">
			<ul class="ext-spring-catalogue__problem-list">
				<li v-for="( problem, index ) in problems" :key="index">{{ problem }}</li>
			</ul>
		</cdx-message>

		<section v-if="pinned.length" class="ext-spring-catalogue__section">
			<h3 class="ext-spring-catalogue__heading">
				{{ $i18n( 'spring-catalogue-pinned' ).text() }}
			</h3>
			<div class="ext-spring-catalogue__list">
				<catalogue-row
					v-for="item in pinned"
					:key="item.key"
					:item="item"
					:selected="selected"
					:disabled="isDisabled( item )"
					:warning="warningFor( item )"
					:is-default="isDefault( item )"
					@update:selected="onSelection"
				></catalogue-row>
			</div>
		</section>

		<section class="ext-spring-catalogue__section">
			<cdx-search-input
				v-model="query"
				class="ext-spring-catalogue__search"
				:clearable="true"
				:placeholder="$i18n( 'spring-catalogue-search-placeholder' ).text()"
				:aria-label="$i18n( 'spring-catalogue-search' ).text()"
			></cdx-search-input>

			<h3 v-if="pinned.length" class="ext-spring-catalogue__heading">
				{{ $i18n( 'spring-catalogue-more' ).text() }}
			</h3>

			<div v-if="matches.length" class="ext-spring-catalogue__list">
				<catalogue-row
					v-for="item in matches"
					:key="item.key"
					:item="item"
					:selected="selected"
					:disabled="isDisabled( item )"
					:warning="warningFor( item )"
					:is-default="isDefault( item )"
					@update:selected="onSelection"
				></catalogue-row>
			</div>

			<p v-else class="ext-spring-catalogue__empty">
				{{ $i18n( 'spring-catalogue-empty' ).text() }}
			</p>
		</section>

		<cdx-field v-if="step.defaultsetting" class="ext-spring-catalogue__default">
			<template #label>
				{{ $i18n( 'spring-catalogue-default' ).text() }}
			</template>
			<cdx-select
				:selected="defaultValue"
				:menu-items="defaultOptions"
				@update:selected="setDefault"
			></cdx-select>
		</cdx-field>
	</div>
</template>

<script>
const { defineComponent } = require( 'vue' );
const { CdxField, CdxMessage, CdxSearchInput, CdxSelect } = require( '../codex.js' );
const CatalogueRow = require( './CatalogueRow.vue' );

// How many entries to show at once when nothing has been searched for.
const PAGE = 25;

module.exports = exports = defineComponent( {
	name: 'SpringCatalogueStep',

	components: {
		CatalogueRow,
		CdxField,
		CdxMessage,
		CdxSearchInput,
		CdxSelect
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

	data() {
		return {
			query: ''
		};
	},

	computed: {
		items() {
			return this.step.items || [];
		},

		selected() {
			return this.answer.items || [];
		},

		pinned() {
			return this.items.filter( ( item ) => item.pinned );
		},

		unpinned() {
			return this.items.filter( ( item ) => !item.pinned );
		},

		/**
		 * @return {Array}
		 */
		matches() {
			const query = this.query.trim().toLowerCase();

			if ( !query ) {
				const chosen = this.unpinned.filter(
					( item ) => this.selected.indexOf( item.key ) !== -1
				);

				if ( this.pinned.length ) {
					return chosen;
				}

				const rest = this.unpinned.filter(
					( item ) => this.selected.indexOf( item.key ) === -1
				);

				return chosen.concat( rest.slice( 0, PAGE ) );
			}

			return this.unpinned.filter( ( item ) => {
				const description = item.description || '';

				return item.name.toLowerCase().indexOf( query ) !== -1 ||
					item.key.toLowerCase().indexOf( query ) !== -1 ||
					description.toLowerCase().indexOf( query ) !== -1;
			} ).slice( 0, PAGE * 2 );
		},

		/**
		 * @return {string[]}
		 */
		resulting() {
			const live = this.step.live || [];
			return live.concat(
				this.selected.filter( ( key ) => live.indexOf( key ) === -1 )
			);
		},

		/**
		 * @return {string[]}
		 */
		problems() {
			const problems = [];
			const seen = {};

			this.selected.forEach( ( key ) => {
				const item = this.items.find( ( candidate ) => candidate.key === key );
				if ( !item ) {
					return;
				}

				if ( item.conflicts && this.resulting.indexOf( item.conflicts ) !== -1 ) {
					const pair = [ key, item.conflicts ].sort().join( '\n' );
					if ( !seen[ pair ] ) {
						seen[ pair ] = true;
						problems.push( this.$i18n(
							'spring-error-conflict', item.name, this.nameOf( item.conflicts )
						).text() );
					}
				}

				this.unmetOf( item ).forEach( ( unmet ) => problems.push( unmet ) );
			} );

			return problems;
		},

		/**
		 * @return {string|null}
		 */
		defaultValue() {
			return this.answer.default || null;
		},

		/**
		 * @return {Array}
		 */
		defaultOptions() {
			return ( this.step.defaultoptions || [] ).filter( ( option ) => {
				const owner = this.items.find(
					( item ) => ( item.skinkey || item.key ) === option.value
				);

				return !owner || this.selected.indexOf( owner.key ) !== -1;
			} );
		}
	},

	methods: {
		/**
		 * @param {Object} item
		 * @return {boolean}
		 */
		isDisabled( item ) {
			if ( !item.available && !item.enabled ) {
				return true;
			}

			const max = this.step.max || 0;
			const chosen = this.selected.indexOf( item.key ) !== -1;

			return max > 0 && !chosen && this.selected.length >= max;
		},

		/**
		 * @param {Object} item
		 * @return {boolean}
		 */
		isDefault( item ) {
			return ( this.step.defaults || [] ).indexOf( item.key ) !== -1;
		},

		/**
		 * @param {Object} item
		 * @return {string}
		 */
		warningFor( item ) {
			if ( this.selected.indexOf( item.key ) === -1 ) {
				return '';
			}

			if ( item.conflicts && this.resulting.indexOf( item.conflicts ) !== -1 ) {
				return this.$i18n(
					'spring-catalogue-conflict', this.nameOf( item.conflicts )
				).text();
			}

			const unmet = ( item.requires || [] ).filter( ( dependency ) => (
				Array.isArray( dependency ) ?
					!dependency.some( ( option ) => this.resulting.indexOf( option ) !== -1 ) :
					this.resulting.indexOf( dependency ) === -1
			) );

			if ( !unmet.length ) {
				return '';
			}

			const names = unmet.map( ( dependency ) => (
				Array.isArray( dependency ) ?
					dependency.map( ( option ) => this.nameOf( option ) ).join(
						this.$i18n( 'pipe-separator' ).text()
					) :
					this.nameOf( dependency )
			) );

			return this.$i18n(
				'spring-catalogue-needs',
				names.join( this.$i18n( 'comma-separator' ).text() ),
				names.length
			).text();
		},

		/**
		 * @param {string} key
		 * @return {string}
		 */
		nameOf( key ) {
			const item = this.items.find( ( candidate ) => candidate.key === key );
			if ( item ) {
				return item.name;
			}

			const related = this.step.related || {};
			return related[ key ] || key;
		},

		/**
		 * @param {Object} item
		 * @return {string[]}
		 */
		unmetOf( item ) {
			const unmet = [];

			( item.requires || [] ).forEach( ( dependency ) => {
				// A nested list means any one of them will do.
				if ( Array.isArray( dependency ) ) {
					const satisfied = dependency.some(
						( option ) => this.resulting.indexOf( option ) !== -1
					);

					if ( !satisfied ) {
						unmet.push( this.$i18n(
							'spring-error-dependency-any',
							item.name,
							dependency.map( ( option ) => this.nameOf( option ) ).join(
								this.$i18n( 'comma-separator' ).text()
							),
							dependency.length
						).text() );
					}

					return;
				}

				if ( this.resulting.indexOf( dependency ) === -1 ) {
					unmet.push( this.$i18n(
						'spring-error-dependency', item.name, this.nameOf( dependency )
					).text() );
				}
			} );

			return unmet;
		},

		/**
		 * @param {string[]} keys
		 */
		onSelection( keys ) {
			keys = this.withDependencies( keys );

			const answer = Object.assign( {}, this.answer, { items: keys } );

			// If the default was just deselected it has to go too.
			if ( answer.default ) {
				const owner = this.items.find(
					( item ) => ( item.skinkey || item.key ) === answer.default
				);

				if ( owner && keys.indexOf( owner.key ) === -1 ) {
					answer.default = null;
				}
			}

			this.$emit( 'update:answer', answer );
		},

		/**
		 * @param {string[]} keys
		 * @return {string[]}
		 */
		withDependencies( keys ) {
			const live = this.step.live || [];
			const resolved = keys.slice();

			const pending = keys.filter(
				( key ) => this.selected.indexOf( key ) === -1
			);

			for ( let at = 0; at < pending.length; at++ ) {
				const item = this.items.find(
					( candidate ) => candidate.key === pending[ at ]
				);

				if ( !item ) {
					continue;
				}

				( item.requires || [] ).forEach( ( dependency ) => {
					if ( Array.isArray( dependency ) ) {
						return;
					}

					if ( resolved.indexOf( dependency ) !== -1 ||
						live.indexOf( dependency ) !== -1
					) {
						return;
					}

					const offered = this.items.find(
						( candidate ) => candidate.key === dependency
					);

					if ( offered && offered.available ) {
						resolved.push( dependency );
						pending.push( dependency );
					}
				} );
			}

			return resolved;
		},

		/**
		 * @param {string} value
		 */
		setDefault( value ) {
			this.$emit( 'update:answer', Object.assign( {}, this.answer, { default: value } ) );
		}
	}
} );
</script>

<style lang="less">
@import 'mediawiki.skin.variables.less';

.ext-spring-catalogue {
	display: flex;
	flex-direction: column;
	gap: @spacing-100;

	&__count {
		margin: 0;
		color: @color-subtle;
		font-size: @font-size-small;
	}

	&__section {
		display: flex;
		flex-direction: column;
		gap: @spacing-50;
	}

	&__heading {
		margin: 0;
		padding: 0;
		border: 0;
		color: @color-emphasized;
		font-size: @font-size-medium;
		font-weight: @font-weight-bold;
	}

	&__list {
		display: flex;
		flex-direction: column;
		gap: @spacing-25;
	}

	&__empty {
		margin: 0;
		color: @color-subtle;
		font-size: @font-size-small;
	}
}
</style>
