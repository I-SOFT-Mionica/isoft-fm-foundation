/**
 * isoft-fm-foundation/category-grid — Block editor component.
 */
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	ToggleControl,
	Spinner,
	Placeholder,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';

import { CategoryPicker, categoryPath } from '../shared/category-picker';

export default function Edit( { attributes, setAttributes } ) {
	const { parent, columns, showCount, showDescription } = attributes;
	const blockProps = useBlockProps();

	// Fetch every category in one call and filter top-level on the client.
	// Earlier we asked the REST endpoint with `parent: 0`, but core-data's
	// resolver memoises queries by stringified params and has known issues
	// with the numeric-zero key — the selector returns undefined forever
	// and the panel hangs on the spinner. Matches the download-list query
	// shape, which doesn't trigger the bug.
	const allCategories = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords( 'taxonomy', 'isoft_fmf_category', {
				per_page: -1,
				_fields: 'id,name,parent',
				orderby: 'name',
				order: 'asc',
			} ),
		[]
	);

	const isLoading = allCategories === null || allCategories === undefined;
	const topCategories = ( allCategories ?? [] ).filter( ( c ) => c.parent === 0 );

	// Only categories that have subcategories make sense as the parent.
	const hasChildren = useMemo( () => {
		const parents = new Set( ( allCategories ?? [] ).map( ( c ) => c.parent ) );
		return ( c ) => parents.has( c.id );
	}, [ allCategories ] );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Categories', 'isoft-fm-foundation' ) }>
					{ isLoading ? (
						<Spinner />
					) : topCategories.length === 0 ? (
						<p style={ { margin: 0, fontSize: '12px', opacity: 0.8 } }>
							{ __(
								'No top-level categories found. Create one under Downloads → Categories first.',
								'isoft-fm-foundation'
							) }
						</p>
					) : (
						<CategoryPicker
							label={ __( 'Show children of', 'isoft-fm-foundation' ) }
							value={ parent }
							onChange={ ( id ) => setAttributes( { parent: id } ) }
							terms={ allCategories }
							filter={ hasChildren }
							help={ __( 'Choose a category to show its subcategories, or leave empty for the top level.', 'isoft-fm-foundation' ) }
						/>
					) }
				</PanelBody>

				<PanelBody title={ __( 'Display', 'isoft-fm-foundation' ) }>
					<RangeControl
						label={ __( 'Columns', 'isoft-fm-foundation' ) }
						value={ columns }
						onChange={ ( val ) => setAttributes( { columns: val } ) }
						min={ 1 }
						max={ 4 }
					/>
					<ToggleControl
						label={ __( 'Show download count', 'isoft-fm-foundation' ) }
						checked={ showCount }
						onChange={ ( val ) => setAttributes( { showCount: val } ) }
					/>
					<ToggleControl
						label={ __( 'Show description', 'isoft-fm-foundation' ) }
						checked={ showDescription }
						onChange={ ( val ) => setAttributes( { showDescription: val } ) }
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<Placeholder
					icon="grid-view"
					label={ __( 'Download Category Grid', 'isoft-fm-foundation' ) }
					instructions={ __(
						'Displays download categories as a grid. Configure in the sidebar. Preview renders on the frontend.',
						'isoft-fm-foundation'
					) }
				>
					<p style={ { margin: 0, fontSize: '12px', opacity: 0.8 } }>
						{ columns }
						{ ' ' }
						{ __( 'columns', 'isoft-fm-foundation' ) }
						{ parent > 0 &&
							' · ' +
								categoryPath( allCategories, parent ) }
					</p>
				</Placeholder>
			</div>
		</>
	);
}
