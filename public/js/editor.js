/**
 * Editor side of the plugin's blocks: all are rendered by PHP, so the editor shows the server's
 * output (ServerSideRender) and a "Variant" panel for the variant attribute.
 */
( ( wp ) => {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl, Disabled } = wp.components;
	const { createElement: el, Fragment } = wp.element;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;

	const LABELS = {
		card: __( 'Card', 'athletics-membership-race-calendar' ),
		plain: __( 'Plain', 'athletics-membership-race-calendar' ),
		table: __( 'Table', 'athletics-membership-race-calendar' ),
		grid: __( 'Card grid', 'athletics-membership-race-calendar' ),
		list: __( 'List', 'athletics-membership-race-calendar' ),
		compact: __( 'Compact', 'athletics-membership-race-calendar' ),
	};

	const names = [
		'athletics-membership-race-calendar/registration',
		'athletics-membership-race-calendar/profile',
		'athletics-membership-race-calendar/member-list',
		'athletics-membership-race-calendar/race-calendar',
	];

	names.forEach( ( name ) => {
		const meta = getBlockType( name );
		const variants = meta?.attributes?.variant?.enum || [];

		registerBlockType( name, {
			edit: ( { attributes, setAttributes } ) => {
				const blockProps = useBlockProps();
				return el(
					Fragment,
					null,
					el(
						InspectorControls,
						null,
						el(
							PanelBody,
							{ title: __( 'Variant', 'athletics-membership-race-calendar' ) },
							variants.length > 1 &&
								el( SelectControl, {
									label: __( 'Block style', 'athletics-membership-race-calendar' ),
									value: attributes.variant,
									options: variants.map( ( v ) => ( { value: v, label: LABELS[ v ] || v } ) ),
									onChange: ( variant ) => setAttributes( { variant } ),
								} ),
							'showFilters' in attributes &&
								el( ToggleControl, {
									label: __( 'Show filters', 'athletics-membership-race-calendar' ),
									checked: attributes.showFilters,
									onChange: ( showFilters ) => setAttributes( { showFilters } ),
								} ),
							'months' in attributes &&
								el( wp.components.RangeControl, {
									label: __( 'Months ahead (0 = as in the settings)', 'athletics-membership-race-calendar' ),
									value: attributes.months,
									min: 0,
									max: 24,
									onChange: ( months ) => setAttributes( { months } ),
								} ),
							'showCategory' in attributes &&
								el( ToggleControl, {
									label: __( 'Show age category', 'athletics-membership-race-calendar' ),
									checked: attributes.showCategory,
									onChange: ( showCategory ) => setAttributes( { showCategory } ),
								} )
						)
					),
					el(
						'div',
						blockProps,
						el( Disabled, null, el( ServerSideRender, { block: name, attributes, skipBlockSupportAttributes: true } ) )
					)
				);
			},
			save: () => null,
		} );
	} );
} )( window.wp );
