/**
 * Searchable category picker shared by the editor sidebar and the blocks.
 *
 * Categories come back from REST as a flat list sorted by their own name,
 * so a subcategory landed wherever its name fell in the alphabet, not under
 * its parent. With hundreds of categories that list was unusable. Here the
 * list is put in tree order (siblings by name), each option is labelled with
 * its full path ("Parent / Child / Grandchild"), and ComboboxControl filters
 * it as you type, ignoring case and accents, so any part of the path finds it.
 */
import { __ } from '@wordpress/i18n';
import { ComboboxControl } from '@wordpress/components';
import { useMemo } from '@wordpress/element';

const byName = ( a, b ) =>
	a.name.localeCompare( b.name, undefined, { numeric: true, sensitivity: 'base' } );

/**
 * Options in tree order with full-path labels.
 *
 * @param {Array}         terms    Terms with id, name, parent (all of them, so paths are complete).
 * @param {Object}        opts
 * @param {Array|null}    opts.only   Ids to offer (null: all).
 * @param {Function|null} opts.filter Extra test on each term (null: none).
 * @return {Array} [{ value: string, label: string }].
 */
export const categoryOptions = ( terms, { only = null, filter = null } = {} ) => {
	if ( ! Array.isArray( terms ) ) {
		return [];
	}
	const byId     = new Map( terms.map( ( t ) => [ t.id, t ] ) );
	const children = new Map();
	terms.forEach( ( t ) => {
		// A term whose parent is missing is treated as a root.
		const key = t.parent && byId.has( t.parent ) ? t.parent : 0;
		if ( ! children.has( key ) ) {
			children.set( key, [] );
		}
		children.get( key ).push( t );
	} );
	children.forEach( ( list ) => list.sort( byName ) );

	const offered = only ? new Set( only.map( Number ) ) : null;
	const out     = [];
	const seen    = new Set();
	const walk    = ( parentId, path ) => {
		( children.get( parentId ) || [] ).forEach( ( t ) => {
			if ( seen.has( t.id ) ) {
				return; // Guard against a parent loop in bad data.
			}
			seen.add( t.id );
			const label = path ? `${ path } / ${ t.name }` : t.name;
			if ( ( ! offered || offered.has( t.id ) ) && ( ! filter || filter( t ) ) ) {
				out.push( { value: String( t.id ), label } );
			}
			walk( t.id, label );
		} );
	};
	walk( 0, '' );
	return out;
};

/**
 * The full path of one category ("Parent / Child"), or '' if unknown.
 *
 * @param {Array}  terms All terms (id, name, parent).
 * @param {number} id    Term id.
 * @return {string} The path.
 */
export const categoryPath = ( terms, id ) =>
	categoryOptions( terms ).find( ( o ) => o.value === String( id ) )?.label ?? '';

/**
 * @param {Object}        props
 * @param {string}        props.label       Field label.
 * @param {boolean}       props.hideLabel   Hide the label visually.
 * @param {number}        props.value       Selected term id (0: none).
 * @param {Function}      props.onChange    Called with the term id (0 when cleared).
 * @param {Array}         props.terms       All terms (id, name, parent).
 * @param {Array|null}    props.only        Ids to offer (null: all).
 * @param {Function|null} props.filter      Extra test on each term.
 * @param {string}        props.help        Help text.
 */
export const CategoryPicker = ( {
	label,
	hideLabel = false,
	value,
	onChange,
	terms,
	only = null,
	filter = null,
	help,
} ) => {
	const options = useMemo(
		() => categoryOptions( terms, { only, filter } ),
		[ terms, only, filter ]
	);
	return (
		<ComboboxControl
			label={ label }
			hideLabelFromVision={ hideLabel }
			value={ value ? String( value ) : null }
			options={ options }
			onChange={ ( next ) => onChange( next ? parseInt( next, 10 ) : 0 ) }
			placeholder={ __( 'Type to search categories', 'isoft-fm-foundation' ) }
			help={ help }
			allowReset
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
};
