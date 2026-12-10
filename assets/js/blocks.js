/**
 * Block editor registration for All Product Reviews.
 *
 * Written as a plain, unbuilt script that talks to the WordPress globals, so the
 * plugin does not need a JavaScript build step. The attribute schema is not
 * duplicated here: it is read from block.json on the server and passed in
 * through the `tillaprBlocks` object.
 */

( function ( blocks, element, components, blockEditor, i18n, serverSideRender ) {
	'use strict';

	if ( ! window.tillaprBlocks || ! window.tillaprBlocks.types ) {
		return;
	}

	/*
	 * Read these once, before anything below runs. The text domain is written as
	 * a literal string at every __() call below, never a variable: the
	 * WordPress.org translation extractor only recognises a literal domain, so a
	 * variable would silently leave the whole block editor untranslatable.
	 */
	var data = window.tillaprBlocks;
	var site = data.settings || {};

	var el = element.createElement;
	var Fragment = element.Fragment;
	var __ = i18n.__;
	var sprintf = i18n.sprintf;

	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;

	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var ToggleControl = components.ToggleControl;
	var TextControl = components.TextControl;
	var TextareaControl = components.TextareaControl;
	var ColorPalette = components.ColorPalette;
	var RangeControl = components.RangeControl;
	var MediaUpload = blockEditor.MediaUpload;
	var MediaUploadCheck = blockEditor.MediaUploadCheck;
	var Button = components.Button;
	var Spinner = components.Spinner;

	/**
	 * Quick colours offered in the style controls.
	 */
	var PALETTE = [
		{ name: __( 'Terracotta', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#B24B33' },
		{ name: __( 'Rust', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#A8432A' },
		{ name: __( 'Pine', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#3D5A45' },
		{ name: __( 'Amber', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#E0A33E' },
		{ name: __( 'Oatmeal', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#FDFBF7' },
		{ name: __( 'Felt', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#F7F2E8' },
		{ name: __( 'Sand', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#E0D2BC' },
		{ name: __( 'Charcoal', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#2B2623' },
		{ name: __( 'Slate', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#3A332F' },
		{ name: __( 'White', 'tillfoundry-all-product-reviews-for-woocommerce' ), color: '#FFFFFF' }
	];

	/**
	 * One labelled colour control.
	 *
	 * @param {string}   key           Attribute name.
	 * @param {string}   label         Visible label.
	 * @param {string}   help          Help text.
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Control.
	 */
	function colorControl( key, label, help, attributes, setAttributes ) {
		return el(
			'div',
			{ key: key, className: 'awr-color-control', role: 'group', 'aria-label': label },
			el( 'span', { className: 'awr-color-control__label' }, label ),
			el( ColorPalette, {
				value: attributes[ key ] || '',
				colors: PALETTE,
				disableCustomColors: false,
				clearable: true,
				onChange: function ( value ) {
					var next = {};

					next[ key ] = value || '';
					setAttributes( next );
				}
			} ),
			help ? el( 'p', { className: 'awr-color-control__help' }, help ) : null
		);
	}

	/**
	 * Colours panel.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function colorsPanel( attributes, setAttributes ) {
		/**
		 * A group heading inside the panel.
		 *
		 * @param {string} text Heading.
		 * @param {string} key  React key.
		 * @return {Element} Heading.
		 */
		function group( text, key ) {
			return el( 'p', { key: key, className: 'awr-panel-heading' }, text );
		}

		var colorKeys = [
			'accentColor', 'bgColor', 'surfaceColor', 'headingColor', 'textColor', 'mutedColor',
			'lineColor', 'starColor', 'buttonColor', 'buttonTextColor', 'badgeColor',
			'badgeTextColor', 'chipColor', 'chipTextColor', 'overlayColor'
		];

		return el(
			PanelBody,
			{ title: __( 'Colours', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
			el(
				'p',
				{ className: 'components-base-control__help' },
				__( 'Leave a colour empty to keep the design default. The quick palette offers the plugin\'s built-in tones; use the picker for anything else.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			group( __( 'Brand and surfaces', 'tillfoundry-all-product-reviews-for-woocommerce' ), 'g-surfaces' ),
			colorControl( 'accentColor', __( 'Accent', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'Links, stars use the star colour below. Empty keeps the design accent.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			colorControl( 'bgColor', __( 'Background', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'surfaceColor', __( 'Cards', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'lineColor', __( 'Borders', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'overlayColor', __( 'Photo overlay', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The dark scrim behind captions on customer photos.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			group( __( 'Text', 'tillfoundry-all-product-reviews-for-woocommerce' ), 'g-text' ),
			colorControl( 'headingColor', __( 'Headings', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'textColor', __( 'Body text', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'mutedColor', __( 'Muted text', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'Dates, counts, hints and metadata.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			group( __( 'Buttons', 'tillfoundry-all-product-reviews-for-woocommerce' ), 'g-buttons' ),
			colorControl( 'buttonColor', __( 'Button background', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'Filters, load more, pagination and the primary buttons.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			colorControl( 'buttonTextColor', __( 'Button text', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			group( __( 'Badges and chips', 'tillfoundry-all-product-reviews-for-woocommerce' ), 'g-badges' ),
			colorControl( 'badgeColor', __( 'Badge background', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The verified buyer badge.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			colorControl( 'badgeTextColor', __( 'Badge text', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			colorControl( 'chipColor', __( 'Chip background', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'Category chips and the small pill labels.', 'tillfoundry-all-product-reviews-for-woocommerce' ), attributes, setAttributes ),
			colorControl( 'chipTextColor', __( 'Chip text', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			group( __( 'Details', 'tillfoundry-all-product-reviews-for-woocommerce' ), 'g-details' ),
			colorControl( 'starColor', __( 'Stars', 'tillfoundry-all-product-reviews-for-woocommerce' ), '', attributes, setAttributes ),
			el(
				Button,
				{
					key: 'reset',
					variant: 'secondary',
					isDestructive: true,
					onClick: function () {
						var cleared = {};

						colorKeys.forEach( function ( key ) {
							cleared[ key ] = '';
						} );

						setAttributes( cleared );
					}
				},
				__( 'Reset every colour', 'tillfoundry-all-product-reviews-for-woocommerce' )
			)
		);
	}

	/**
	 * Size and spacing panel.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function sizePanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Size & spacing', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
			el( SelectControl, {
				key: 'textSize',
				label: __( 'Text size', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.textSize || '',
				options: [
					{ label: __( 'Design default', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'Smaller', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 's' },
					{ label: __( 'Normal', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'm' },
					{ label: __( 'Larger', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'l' }
				],
				onChange: function ( value ) {
					setAttributes( { textSize: value } );
				}
			} ),
			el( SelectControl, {
				key: 'spacing',
				label: __( 'Spacing', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.spacing || '',
				options: [
					{ label: __( 'Design default', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'Compact', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'compact' },
					{ label: __( 'Comfortable', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'comfortable' },
					{ label: __( 'Spacious', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'spacious' }
				],
				onChange: function ( value ) {
					setAttributes( { spacing: value } );
				}
			} ),
			el( RangeControl, {
				key: 'radius',
				label: __( 'Corner radius (px)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( '0 keeps the design radius.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.radius || 0,
				min: 0,
				max: 32,
				onChange: function ( value ) {
					setAttributes( { radius: value || 0 } );
				}
			} ),
			el( RangeControl, {
				key: 'photoSize',
				label: __( 'Photo thumbnail size (px)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( '0 keeps the design size.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.photoSize || 0,
				min: 0,
				max: 200,
				step: 4,
				onChange: function ( value ) {
					setAttributes( { photoSize: value || 0 } );
				}
			} ),
			el( RangeControl, {
				key: 'photoHeight',
				label: __( 'Photo panel height (px)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Used by the Lookbook tiles and the photo gallery. 0 keeps the design height.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.photoHeight || 0,
				min: 0,
				max: 600,
				step: 10,
				onChange: function ( value ) {
					setAttributes( { photoHeight: value || 0 } );
				}
			} ),
			el( RangeControl, {
				key: 'avatarSize',
				label: __( 'Avatar size (px)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( '0 keeps the design size.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.avatarSize || 0,
				min: 0,
				max: 96,
				step: 4,
				onChange: function ( value ) {
					setAttributes( { avatarSize: value || 0 } );
				}
			} )
		);
	}

	/**
	 * Image picker backed by the media library, with a paste-a-URL fallback.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @param {string}   label         Field label.
	 * @return {Element} Control.
	 */
	function imageControl( attributes, setAttributes, label ) {
		var url = attributes.imageUrl || '';
		var id = parseInt( attributes.imageId, 10 ) || 0;

		return el(
			'div',
			{ className: 'awr-image-control' },
			el( 'span', { className: 'awr-color-control__label' }, label ),
			url
				? el( 'img', { className: 'awr-image-control__preview', src: url, alt: '' } )
				: null,
			el(
				MediaUploadCheck,
				{ key: 'check' },
				el( MediaUpload, {
					allowedTypes: [ 'image' ],
					value: id,
					onSelect: function ( media ) {
						setAttributes( {
							imageId: media && media.id ? media.id : 0,
							imageUrl: media && media.url ? media.url : '',
							imageAlt: media && media.alt ? media.alt : ''
						} );
					},
					render: function ( open ) {
						return el(
							Button,
							{ variant: 'secondary', onClick: open.open },
							url ? __( 'Replace image', 'tillfoundry-all-product-reviews-for-woocommerce' ) : __( 'Choose image', 'tillfoundry-all-product-reviews-for-woocommerce' )
						);
					}
				} )
			),
			url
				? el(
					Button,
					{
						key: 'clear',
						variant: 'link',
						isDestructive: true,
						onClick: function () {
							setAttributes( { imageId: 0, imageUrl: '', imageAlt: '' } );
						}
					},
					__( 'Remove image', 'tillfoundry-all-product-reviews-for-woocommerce' )
				)
				: null,
			el( TextControl, {
				key: 'url',
				label: __( 'Or paste an image URL', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: url,
				onChange: function ( value ) {
					setAttributes( { imageUrl: value, imageId: 0 } );
				}
			} )
		);
	}

	/**
	 * Query panel for the single review blocks: which reviews to look at.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function queryPanel( attributes, setAttributes ) {
		var controls = [
			el( TextControl, {
				key: 'productId',
				label: __( 'Limit to a product ID', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Comma separate several IDs.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.productId || '',
				onChange: function ( value ) {
					setAttributes( { productId: value } );
				}
			} ),
			el( TextControl, {
				key: 'category',
				label: __( 'Limit to a product category', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'The category slug.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.category || '',
				onChange: function ( value ) {
					setAttributes( { category: value } );
				}
			} )
		];

		if ( undefined !== attributes.rating ) {
			controls.push( el( SelectControl, {
				key: 'rating',
				label: __( 'Only this rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.rating || '',
				options: [
					{ label: __( 'Any rating', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: '5', value: '5' },
					{ label: '4', value: '4' },
					{ label: '3', value: '3' },
					{ label: '2', value: '2' },
					{ label: '1', value: '1' }
				],
				onChange: function ( value ) {
					setAttributes( { rating: value } );
				}
			} ) );
		}

		if ( undefined !== attributes.photos ) {
			controls.push( el( SelectControl, {
				key: 'photos',
				label: __( 'Photos', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.photos || '',
				options: [
					{ label: __( 'Any review', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'Only with photos', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'yes' }
				],
				onChange: function ( value ) {
					setAttributes( { photos: value } );
				}
			} ) );
		}

		controls.push( el( SelectControl, {
			key: 'orderby',
			label: __( 'Order by', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			value: attributes.orderby || 'date',
			options: [
				{ label: __( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'date' },
				{ label: __( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'rating' },
				{ label: __( 'Random', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'random' }
			],
			onChange: function ( value ) {
				setAttributes( { orderby: value } );
			}
		} ) );

		controls.push( el( SelectControl, {
			key: 'order',
			label: __( 'Order', 'tillfoundry-all-product-reviews-for-woocommerce' ),
			value: attributes.order || 'DESC',
			options: [
				{ label: __( 'Newest first', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'DESC' },
				{ label: __( 'Oldest first', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'ASC' }
			],
			onChange: function ( value ) {
				setAttributes( { order: value } );
			}
		} ) );

		return el( PanelBody, { title: __( 'Query', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false }, controls );
	}

	/**
	 * Content panel for the hero block.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function heroPanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Hero content', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true },
			el( TextControl, {
				key: 'title',
				label: __( 'Headline', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.title || '',
				onChange: function ( value ) {
					setAttributes( { title: value } );
				}
			} ),
			el( TextareaControl, {
				key: 'intro',
				label: __( 'Intro paragraph', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.intro || '',
				onChange: function ( value ) {
					setAttributes( { intro: value } );
				}
			} ),
			el( ToggleControl, {
				key: 'showRating',
				label: __( 'Show the rating line', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Built from your real reviews.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: undefined === attributes.showRating ? true : !! attributes.showRating,
				onChange: function ( value ) {
					setAttributes( { showRating: value } );
				}
			} ),
			el( TextControl, {
				key: 'ratingLabel',
				label: __( 'Who the customers are', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Optional. "4.9 from 2,300 knitwear lovers" when filled, otherwise "4.9 from 2,300 reviews".', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.ratingLabel || '',
				onChange: function ( value ) {
					setAttributes( { ratingLabel: value } );
				}
			} ),
			imageControl( attributes, setAttributes, __( 'Hero image', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			el( TextControl, {
				key: 'buttonLabel',
				label: __( 'Button label', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.buttonLabel || '',
				onChange: function ( value ) {
					setAttributes( { buttonLabel: value } );
				}
			} ),
			el( TextControl, {
				key: 'buttonUrl',
				label: __( 'Button link', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.buttonUrl || '',
				onChange: function ( value ) {
					setAttributes( { buttonUrl: value } );
				}
			} ),
			el( TextControl, {
				key: 'linkLabel',
				label: __( 'Text link label', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Optional second action. Leave empty for none.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.linkLabel || '',
				onChange: function ( value ) {
					setAttributes( { linkLabel: value } );
				}
			} ),
			el( TextControl, {
				key: 'linkUrl',
				label: __( 'Text link URL', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.linkUrl || '',
				onChange: function ( value ) {
					setAttributes( { linkUrl: value } );
				}
			} )
		);
	}

	/**
	 * Quote panel for the hero block.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function heroQuotePanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Floating quote', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
			el(
				'p',
				{ className: 'components-base-control__help' },
				__( 'By default the card quotes your strongest review, with their name.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			el( ToggleControl, {
				key: 'showQuote',
				label: __( 'Show the quote card', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: undefined === attributes.showQuote ? true : !! attributes.showQuote,
				onChange: function ( value ) {
					setAttributes( { showQuote: value } );
				}
			} ),
			el( TextareaControl, {
				key: 'quoteText',
				label: __( 'Quote', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.quoteText || '',
				onChange: function ( value ) {
					setAttributes( { quoteText: value } );
				}
			} ),
			el( TextControl, {
				key: 'quoteAuthor',
				label: __( 'Attributed to', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.quoteAuthor || '',
				onChange: function ( value ) {
					setAttributes( { quoteAuthor: value } );
				}
			} )
		);
	}

	/**
	 * Content panel for the featured review block.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function featuredPanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Featured review', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true },
			el(
				'p',
				{ className: 'components-base-control__help' },
				__( 'Shows your strongest review: a verified purchase that has a photo. Narrow it down under Query.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			imageControl( attributes, setAttributes, __( 'Photo (optional)', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			el(
				'p',
				{ key: 'imagehelp', className: 'components-base-control__help' },
				__( 'Without a photo the customer\'s own picture is used, then the product image.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			)
		);
	}

	/**
	 * Show or hide panel, scoped to the parts the given block renders.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @param {string}   block         Block name.
	 * @return {Element|null} Panel, or null when the block's switches live elsewhere.
	 */
	function partsPanel( attributes, setAttributes, block ) {
		/**
		 * One toggle row.
		 *
		 * @param {string} key   Attribute name.
		 * @param {string} label Visible label.
		 * @param {string} help  Optional help text.
		 * @return {Element} Toggle.
		 */
		function toggle( key, label, help ) {
			return el( ToggleControl, {
				key: key,
				label: label,
				help: help,
				checked: undefined === attributes[ key ] ? true : !! attributes[ key ],
				onChange: function ( value ) {
					var next = {};

					next[ key ] = value;
					setAttributes( next );
				}
			} );
		}

		/**
		 * Wrap the given rows in the shared panel.
		 *
		 * @param {Element[]} children Toggle rows.
		 * @return {Element} Panel.
		 */
		function panel( children ) {
			return el(
				PanelBody,
				{ title: __( 'Show or hide', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
				children
			);
		}

		/*
		 * Each block gets only the switches its own renderer reads. The panel
		 * used to list every switch for every block, so the Rating, Hero and
		 * Featured inspectors showed a dozen toggles that changed nothing: an
		 * attribute a block does not declare is dropped when the block is
		 * saved, so those switches silently reverted the next time the post
		 * was loaded.
		 */
		if ( 'all-reviews/summary' === block ) {
			return panel( [
				toggle( 'showScore', __( 'Average rating', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showBars', __( 'Rating bars', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showReset', __( 'Clear rating link', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showCount', __( 'Review count', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
			] );
		}

		if ( 'all-reviews/rating' === block ) {
			// showCount has its own switch in the Content panel above.
			return panel( [
				toggle( 'showRating', __( 'Stars', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
			] );
		}

		if ( 'all-reviews/hero' === block ) {
			// The rating and quote switches live in the Hero content and
			// Floating quote panels above.
			return null;
		}

		if ( 'all-reviews/featured' === block ) {
			return panel( [
				toggle( 'showQuoteMark', __( 'Quote mark', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showRating', __( 'Stars', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showProduct', __( 'Product', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				toggle( 'showDate', __( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
			] );
		}

		return panel( [
			el( 'p', { key: 'sections', className: 'awr-panel-heading' }, __( 'Page sections', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showHero', __( 'Hero / heading', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The design hero with the heading, eyebrow and intro.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showStats', __( 'Stats', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The stat row, strip or band of numbers.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showGridHead', __( 'Section heading above the cards', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'Uses the heading above the cards field.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showFeatured', __( 'Featured story', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The wide card the Journal and Customer Stories open with.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showGallery', __( 'Photo gallery', 'tillfoundry-all-product-reviews-for-woocommerce' ), __( 'The customer photo wall, when the reviews have photos.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showSummary', __( 'Rating summary', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showFilters', __( 'Filter bar', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			el( 'p', { key: 'each', className: 'awr-panel-heading' }, __( 'Each review', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showRating', __( 'Stars', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showContent', __( 'Review text', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showPhotos', __( 'Customer photos', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showVerified', __( 'Verified badge', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showAvatar', __( 'Avatar', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showDate', __( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showProduct', __( 'Product', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showPermalink', __( 'Review link', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			toggle( 'showCount', __( 'Review count', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
		] );
	}

	/**
	 * Layout panel: columns, rows and pagination.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function layoutPanel( attributes, setAttributes ) {
		var columns = attributes.columns || site.columns || 3;
		var isGrid = [ 'testimonials', 'stories', 'journal', 'lookbook', 'list' ].indexOf( attributes.layout || site.layout ) !== -1;

		return el(
			PanelBody,
			{ title: __( 'Layout', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true },
			el( RangeControl, {
				key: 'columns',
				label: __( 'Columns', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: isGrid ? __( 'How many reviews sit side by side.', 'tillfoundry-all-product-reviews-for-woocommerce' ) : '',
				value: columns,
				min: 1,
				max: 4,
				onChange: function ( value ) {
					setAttributes( { columns: value || 1 } );
				}
			} ),
			el( RangeControl, {
				key: 'rows',
				label: __( 'Rows per page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Rows times columns sets the reviews per page. 0 uses the reviews per page value below.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.rows || 0,
				min: 0,
				max: 10,
				onChange: function ( value ) {
					setAttributes( { rows: value || 0 } );
				}
			} ),
			el( SelectControl, {
				key: 'masonry',
				label: __( 'Card layout', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.masonry || '',
				options: [
					{ label: __( 'Design default', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'Masonry (staggered heights)', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'yes' },
					{ label: __( 'Aligned rows', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'no' }
				],
				onChange: function ( value ) {
					setAttributes( { masonry: value } );
				}
			} ),
			el( RangeControl, {
				key: 'perPage',
				label: __( 'Reviews per page', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Ignored when rows per page is set.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.perPage || site.perPage || 6,
				min: 1,
				max: 50,
				onChange: function ( value ) {
					setAttributes( { perPage: value || 1 } );
				}
			} )
		);
	}

	/**
	 * The site default layout entry.
	 *
	 * @return {Object} Layout object.
	 */
	function defaultLayout() {
		return findLayout( site.layout ) || { slug: '', label: site.layout, columns: 'yes' };
	}

	/**
	 * Find a layout by slug.
	 *
	 * @param {string} slug Layout slug.
	 * @return {Object|undefined} Layout object.
	 */
	function findLayout( slug ) {
		return ( data.layouts || [] ).filter( function ( layout ) {
			return layout.slug === slug;
		} )[ 0 ];
	}

	/**
	 * Whether a layout uses the columns setting.
	 *
	 * @param {string} slug Layout slug.
	 * @return {boolean} True when columns apply.
	 */
	function usesColumns( slug ) {
		var layout = findLayout( slug || site.layout );

		return !! layout && 'yes' === layout.columns;
	}

	/**
	 * The small wireframe shown inside a design option.
	 *
	 * @param {string} slug Layout slug.
	 * @return {Element} Preview element.
	 */
	function previewSpan( slug ) {
		var bars = [];

		for ( var index = 0; index < 6; index++ ) {
			bars.push( el( 'i', { key: index } ) );
		}

		return el(
			'span',
			{ className: 'awr-preview awr-preview--' + slug, 'aria-hidden': 'true' },
			bars
		);
	}

	/**
	 * The visual design picker.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Picker element.
	 */
	function layoutPicker( attributes, setAttributes ) {
		var options = [ { slug: '', label: '', description: '' } ].concat( data.layouts || [] );

		return el(
			'div',
			{ className: 'awr-block-layouts' },
			options.map( function ( option ) {
				var isDefault = '' === option.slug;
				var slug = isDefault ? defaultLayout().slug : option.slug;
				var current = attributes.layout || '';
				var isSelected = isDefault ? '' === current : current === slug;

				return el(
					'button',
					{
						key: option.slug || 'default',
						type: 'button',
						className: 'awr-layout' + ( isSelected ? ' is-selected' : '' ),
						title: isDefault
							? __( 'Use the design chosen on All Reviews → Review Page', 'tillfoundry-all-product-reviews-for-woocommerce' )
							: option.description,
						onClick: function () {
							setAttributes( { layout: option.slug } );
						}
					},
					isDefault
						? el( 'span', { className: 'awr-preview awr-preview--default', 'aria-hidden': 'true' } )
						: previewSpan( slug ),
					el(
						'span',
						{ className: 'awr-layout__name' },
						isDefault
							/* translators: %s: name of the site-wide review page design. */
							? sprintf( __( 'Site default (%s)', 'tillfoundry-all-product-reviews-for-woocommerce' ), defaultLayout().label || site.layout )
							: option.label
					)
				);
			} )
		);
	}

	/**
	 * Accent-only design panel for the blocks that have no page layout.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function accentPanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Design', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
			el(
				'div',
				{ className: 'components-base-control' },
				el( 'label', { className: 'components-base-control__label' }, __( 'Accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				el( ColorPalette, {
					value: attributes.accent || site.accent,
					onChange: function ( value ) {
						setAttributes( { accent: value || '' } );
					}
				} ),
				el(
					'p',
					{ className: 'components-base-control__help' },
					attributes.accent
						? el(
							Button,
							{
								variant: 'link',
								onClick: function () {
									setAttributes( { accent: '' } );
								}
							},
							__( 'Use the site accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' )
						)
						: __( 'Using the site accent colour.', 'tillfoundry-all-product-reviews-for-woocommerce' )
				)
			)
		);
	}

	/**
	 * Design panel.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function designPanel( attributes, setAttributes ) {
		var children = [
			el(
				'p',
				{ key: 'hint', className: 'components-base-control__help' },
				__( 'Leave a design on "Site default" to follow All Reviews → Review Page.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			layoutPicker( attributes, setAttributes )
		];

		if ( usesColumns( attributes.layout ) ) {
			children.push(
				el( SelectControl, {
					key: 'columns',
					label: __( 'Columns', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					value: String( attributes.columns || 0 ),
					options: [
						/* translators: %s: name of the site-wide default column count. */
						{ label: sprintf( __( 'Site default (%s)', 'tillfoundry-all-product-reviews-for-woocommerce' ), String( site.columns ) ), value: '0' },
						{ label: '2', value: '2' },
						{ label: '3', value: '3' },
						{ label: '4', value: '4' }
					],
					onChange: function ( value ) {
						setAttributes( { columns: parseInt( value, 10 ) || 0 } );
					}
				} )
			);
		}

		children.push(
			el(
				'div',
				{ key: 'accent', className: 'components-base-control' },
				el( 'label', { className: 'components-base-control__label' }, __( 'Accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
				el( ColorPalette, {
					value: attributes.accent || site.accent,
					onChange: function ( value ) {
						setAttributes( { accent: value || '' } );
					}
				} ),
				el(
					'p',
					{ className: 'components-base-control__help' },
					attributes.accent
						? el(
							Button,
							{
								variant: 'link',
								onClick: function () {
									setAttributes( { accent: '' } );
								}
							},
							__( 'Use the site accent colour', 'tillfoundry-all-product-reviews-for-woocommerce' )
						)
						: __( 'Using the site accent colour.', 'tillfoundry-all-product-reviews-for-woocommerce' )
				)
			)
		);

		return el( PanelBody, { title: __( 'Design', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true }, children );
	}

	/**
	 * Content panel for the review list.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function contentPanel( attributes, setAttributes ) {
		var toggles = [
			[ 'showSummary', __( 'Rating summary', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showFilters', __( 'Filter bar', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showSearch', __( 'Search box', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showPhotoFilter', __( '"With photos only" filter', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showProduct', __( 'Product name', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showAvatar', __( 'Customer avatars', 'tillfoundry-all-product-reviews-for-woocommerce' ) ],
			[ 'showDate', __( 'Review dates', 'tillfoundry-all-product-reviews-for-woocommerce' ) ]
		];

		var children = [
			el(
				'p',
				{ key: 'hint', className: 'components-base-control__help' },
				__( 'These switches always win over the site settings.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			el( TextControl, {
				key: 'title',
				label: __( 'Heading', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.title || '',
				onChange: function ( value ) {
					setAttributes( { title: value } );
				}
			} ),
			el( TextControl, {
				key: 'perPage',
				type: 'number',
				label: __( 'Reviews per page (0 = site default)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.perPage || 0,
				min: 0,
				max: 200,
				onChange: function ( value ) {
					setAttributes( { perPage: parseInt( value, 10 ) || 0 } );
				}
			} ),
			el( SelectControl, {
				key: 'pagination',
				label: __( 'Pagination', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.pagination || '',
				options: [
					/* translators: %s: name of the site-wide default pagination style. */
					{ label: sprintf( __( 'Site default (%s)', 'tillfoundry-all-product-reviews-for-woocommerce' ), String( site.pagination ) ), value: '' },
					{ label: __( 'Numbered pages', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'numbers' },
					{ label: __( 'Load more button', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'loadmore' },
					{ label: __( 'Show every review', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'none' }
				],
				onChange: function ( value ) {
					setAttributes( { pagination: value } );
				}
			} )
		];

		toggles.forEach( function ( toggle ) {
			children.push(
				el( ToggleControl, {
					key: toggle[ 0 ],
					label: toggle[ 1 ],
					checked: !! attributes[ toggle[ 0 ] ],
					onChange: function ( value ) {
						var changes = {};
						changes[ toggle[ 0 ] ] = value;
						setAttributes( changes );
					}
				} )
			);
		} );

		return el( PanelBody, { title: __( 'Content', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false }, children );
	}

	/**
	 * Filters panel.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @param {boolean}  withSorting   Whether sorting controls apply.
	 * @return {Element} Panel.
	 */
	function filtersPanel( attributes, setAttributes, withSorting, withRating ) {
		var children = [
			/*
			 * The Summary block's stats always aggregate every star, so its
			 * renderer ignores a rating filter; omit the control there instead
			 * of offering one whose value changes nothing.
			 */
			false === withRating ? null : el( SelectControl, {
				key: 'rating',
				label: __( 'Only this rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: String( attributes.rating || 0 ),
				options: [
					{ label: __( 'Any rating', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '0' },
					{ label: __( '5 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '5' },
					{ label: __( '4 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '4' },
					{ label: __( '3 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '3' },
					{ label: __( '2 stars', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '2' },
					{ label: __( '1 star', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '1' }
				],
				onChange: function ( value ) {
					setAttributes( { rating: parseInt( value, 10 ) || 0 } );
				}
			} ),
			el( SelectControl, {
				key: 'verified',
				label: __( 'Authors', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.verified || '',
				options: [
					{ label: __( 'Any author', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'Verified owners only', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'yes' },
					{ label: __( 'Not verified owners', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'no' }
				],
				onChange: function ( value ) {
					setAttributes( { verified: value } );
				}
			} ),
			el( SelectControl, {
				key: 'photos',
				label: __( 'Photos', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.photos || '',
				options: [
					{ label: __( 'Any', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: '' },
					{ label: __( 'With photos only', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'yes' },
					{ label: __( 'Without photos', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'no' }
				],
				onChange: function ( value ) {
					setAttributes( { photos: value } );
				}
			} ),
			el( TextControl, {
				key: 'productId',
				label: __( 'Product IDs (comma separated)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.productId || '',
				onChange: function ( value ) {
					setAttributes( { productId: value } );
				}
			} ),
			el( TextControl, {
				key: 'category',
				label: __( 'Product category slugs', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.category || '',
				onChange: function ( value ) {
					setAttributes( { category: value } );
				}
			} ),
			el( TextControl, {
				key: 'search',
				label: __( 'Pre-filled search', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.search || '',
				onChange: function ( value ) {
					setAttributes( { search: value } );
				}
			} )
		];

		if ( withSorting ) {
			children.push(
				el( SelectControl, {
					key: 'orderby',
					label: __( 'Sort by', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					value: attributes.orderby || 'date',
					options: [
						{ label: __( 'Date', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'date' },
						{ label: __( 'Rating', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'rating' },
						{ label: __( 'Random', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'random' }
					],
					onChange: function ( value ) {
						setAttributes( { orderby: value } );
					}
				} ),
				el( SelectControl, {
					key: 'order',
					label: __( 'Order', 'tillfoundry-all-product-reviews-for-woocommerce' ),
					value: attributes.order || 'DESC',
					options: [
						{ label: __( 'Descending', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'DESC' },
						{ label: __( 'Ascending', 'tillfoundry-all-product-reviews-for-woocommerce' ), value: 'ASC' }
					],
					onChange: function ( value ) {
						setAttributes( { order: value } );
					}
				} )
			);
		}

		return el( PanelBody, { title: __( 'Filters', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false }, children );
	}

	/**
	 * Page sections panel for the Testimonials and Stories designs.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function pagePanel( attributes, setAttributes ) {
		var design = attributes.layout || site.layout;

		if ( 'testimonials' !== design && 'stories' !== design ) {
			return el(
				PanelBody,
				{ title: __( 'Page sections', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
				el(
					'p',
					{ className: 'components-base-control__help' },
					__( 'These sections belong to the Testimonials and Stories designs. Choose one under Design to use them.', 'tillfoundry-all-product-reviews-for-woocommerce' )
				)
			);
		}

		return el(
			PanelBody,
			{ title: __( 'Page sections', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: false },
			el(
				'p',
				{ key: 'hint', className: 'components-base-control__help' },
				__( 'The hero, the card grid, the photo gallery and the closing band.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			),
			el( TextControl, {
				key: 'eyebrow',
				label: __( 'Eyebrow label', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.eyebrow || '',
				placeholder: __( 'e.g. Testimonials', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				onChange: function ( value ) {
					setAttributes( { eyebrow: value } );
				}
			} ),
			el( TextareaControl, {
				key: 'intro',
				label: __( 'Intro paragraph', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.intro || '',
				onChange: function ( value ) {
					setAttributes( { intro: value } );
				}
			} ),
			el( TextControl, {
				key: 'heroImage',
				label: __( 'Hero image URL (Testimonials)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.heroImage || '',
				onChange: function ( value ) {
					setAttributes( { heroImage: value } );
				}
			} ),
			el( TextControl, {
				key: 'gridTitle',
				label: __( 'Heading above the cards', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.gridTitle || '',
				placeholder: __( 'e.g. Stories of Warmth', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				onChange: function ( value ) {
					setAttributes( { gridTitle: value } );
				}
			} ),
			el( TextControl, {
				key: 'galleryTitle',
				label: __( 'Heading above the photo gallery (Stories)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.galleryTitle || '',
				placeholder: __( 'e.g. In the wild', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				onChange: function ( value ) {
					setAttributes( { galleryTitle: value } );
				}
			} ),
			el( TextControl, {
				key: 'galleryNote',
				label: __( 'Note beside the gallery heading', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.galleryNote || '',
				onChange: function ( value ) {
					setAttributes( { galleryNote: value } );
				}
			} ),
			el( ToggleControl, {
				key: 'showCategories',
				label: __( 'Show product category chips', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: undefined === attributes.showCategories ? true : !! attributes.showCategories,
				onChange: function ( value ) {
					setAttributes( { showCategories: value } );
				}
			} ),
			el( TextareaControl, {
				key: 'closingQuote',
				label: __( 'Closing heading or quote', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.closingQuote || '',
				onChange: function ( value ) {
					setAttributes( { closingQuote: value } );
				}
			} ),
			el( TextControl, {
				key: 'closingByline',
				label: __( 'Closing note', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.closingByline || '',
				onChange: function ( value ) {
					setAttributes( { closingByline: value } );
				}
			} ),
			el( TextControl, {
				key: 'ctaLabel',
				label: __( 'Button label (Stories)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.ctaLabel || '',
				onChange: function ( value ) {
					setAttributes( { ctaLabel: value } );
				}
			} ),
			el( TextControl, {
				key: 'ctaUrl',
				label: __( 'Button link (Stories)', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.ctaUrl || '',
				onChange: function ( value ) {
					setAttributes( { ctaUrl: value } );
				}
			} )
		);
	}

	/**
	 * Compact content panel for the rating block.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function ratingContentPanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Content', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true },
			el( TextControl, {
				label: __( 'Label above the score', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.label || '',
				placeholder: __( 'e.g. Excellent', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				onChange: function ( value ) {
					setAttributes( { label: value } );
				}
			} ),
			el( ToggleControl, {
				label: __( 'Show the number of reviews', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: !! attributes.showCount,
				onChange: function ( value ) {
					setAttributes( { showCount: value } );
				}
			} )
		);
	}

	/**
	 * Preview placeholder shown before the server render arrives.
	 *
	 * @return {Element} Placeholder.
	 */
	function loadingPreview() {
		return el(
			'div',
			{ className: 'awr-block-preview__loading' },
			el( Spinner, {} ),
			el( 'p', {}, __( 'Loading reviews…', 'tillfoundry-all-product-reviews-for-woocommerce' ) )
		);
	}

	/**
	 * Placeholder shown when the block has nothing to display.
	 *
	 * The review blocks are empty when the filters match nothing. The review
	 * form is empty for a different reason — WooCommerce is inactive or photo
	 * collection is off — so it must not tell the editor "no reviews match",
	 * which is not a thing a form can do.
	 *
	 * @param {string} blockName Block being previewed.
	 * @return {Element} Placeholder.
	 */
	function emptyPreview( blockName ) {
		var isForm = 'all-reviews/photo-submission' === blockName;

		return el(
			'div',
			{ className: 'awr-block-preview__loading awr-block-preview__empty' },
			el(
				'p',
				{},
				isForm
					? __( 'This review form is not available yet. Check that WooCommerce is active and that photo review submissions are enabled.', 'tillfoundry-all-product-reviews-for-woocommerce' )
					: __( 'No reviews match these settings yet.', 'tillfoundry-all-product-reviews-for-woocommerce' )
			)
		);
	}

	/**
	 * Best-effort human readable detail from a failed ServerSideRender request.
	 *
	 * The shape is never assumed: the response can be a string, a parsed error
	 * object or an apiFetch error. Anything unrecognised renders no detail line
	 * rather than the string "[object Object]".
	 *
	 * @param {*} response Response passed by ServerSideRender.
	 * @return {string} Detail text, or an empty string.
	 */
	function errorDetail( response ) {
		if ( ! response ) {
			return '';
		}

		if ( 'string' === typeof response ) {
			return response;
		}

		if ( 'string' === typeof response.message ) {
			return response.message;
		}

		if ( response.error && 'string' === typeof response.error.message ) {
			return response.error.message;
		}

		return '';
	}

	/**
	 * Placeholder shown when the server render fails.
	 *
	 * @param {Object} props Props supplied by ServerSideRender.
	 * @return {Element} Placeholder.
	 */
	function errorPreview( props ) {
		var detail = errorDetail( props ? props.response : null );

		return el(
			'div',
			{
				className: 'awr-block-preview__loading awr-block-preview__error',
				role: 'alert'
			},
			el( 'p', {}, __( 'The review preview could not be loaded.', 'tillfoundry-all-product-reviews-for-woocommerce' ) ),
			detail ? el( 'p', { className: 'awr-block-preview__error-detail' }, detail ) : null
		);
	}

	/**
	 * Content panel for the photo review submission block.
	 *
	 * @param {Object}   attributes    Block attributes.
	 * @param {Function} setAttributes Setter.
	 * @return {Element} Panel.
	 */
	function submissionPanel( attributes, setAttributes ) {
		return el(
			PanelBody,
			{ title: __( 'Review form', 'tillfoundry-all-product-reviews-for-woocommerce' ), initialOpen: true },
			el( TextControl, {
				key: 'productId',
				label: __( 'Product ID', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				help: __( 'Leave empty on a single product page to use that product.', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.productId || '',
				onChange: function ( value ) {
					setAttributes( { productId: value } );
				}
			} ),
			el( TextControl, {
				key: 'title',
				label: __( 'Heading', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.title || '',
				onChange: function ( value ) {
					setAttributes( { title: value } );
				}
			} ),
			el( TextareaControl, {
				key: 'intro',
				label: __( 'Intro paragraph', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.intro || '',
				onChange: function ( value ) {
					setAttributes( { intro: value } );
				}
			} ),
			el( TextControl, {
				key: 'submitLabel',
				label: __( 'Submit button label', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				value: attributes.submitLabel || '',
				onChange: function ( value ) {
					setAttributes( { submitLabel: value } );
				}
			} ),
			el( ToggleControl, {
				key: 'allowRating',
				label: __( 'Ask for a star rating', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: undefined === attributes.allowRating ? true : !! attributes.allowRating,
				onChange: function ( value ) {
					setAttributes( { allowRating: value } );
				}
			} ),
			el( ToggleControl, {
				key: 'requirePhotos',
				label: __( 'Require at least one photo', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: !! attributes.requirePhotos,
				onChange: function ( value ) {
					setAttributes( { requirePhotos: value } );
				}
			} ),
			el( ToggleControl, {
				key: 'requireLogin',
				label: __( 'Only signed-in customers', 'tillfoundry-all-product-reviews-for-woocommerce' ),
				checked: !! attributes.requireLogin,
				onChange: function ( value ) {
					setAttributes( { requireLogin: value } );
				}
			} )
		);
	}

	Object.keys( data.types ).forEach( function ( name ) {
		var type = data.types[ name ];

		/*
		 * block.json is the canonical English source for the title, description
		 * and keywords, but this client registration is what the editor actually
		 * reads to name and search the block. Translate the values here at
		 * runtime so they resolve against the script translations loaded for
		 * this handle; passing them through raw would leave the block English on
		 * a translated site.
		 */
		blocks.registerBlockType( name, {
			title: type.title ? __( type.title, 'tillfoundry-all-product-reviews-for-woocommerce' ) : name,
			description: type.description ? __( type.description, 'tillfoundry-all-product-reviews-for-woocommerce' ) : '',
			icon: type.icon,
			keywords: Array.isArray( type.keywords ) ? type.keywords.map( function ( keyword ) {
				return __( keyword, 'tillfoundry-all-product-reviews-for-woocommerce' );
			} ) : [],
			attributes: type.attributes,
			edit: function ( props ) {
				var attributes = props.attributes;
				var setAttributes = props.setAttributes;
				var panels = [];

				if ( 'all-reviews/reviews' === name ) {
					panels.push( designPanel( attributes, setAttributes ) );
					panels.push( layoutPanel( attributes, setAttributes ) );
					panels.push( contentPanel( attributes, setAttributes ) );
					panels.push( partsPanel( attributes, setAttributes, name ) );
					panels.push( colorsPanel( attributes, setAttributes ) );
					panels.push( sizePanel( attributes, setAttributes ) );
					panels.push( pagePanel( attributes, setAttributes ) );
					panels.push( filtersPanel( attributes, setAttributes, true ) );
				} else if ( 'all-reviews/rating' === name ) {
					panels.push( accentPanel( attributes, setAttributes ) );
					panels.push( ratingContentPanel( attributes, setAttributes ) );
					panels.push( partsPanel( attributes, setAttributes, name ) );
				} else if ( 'all-reviews/hero' === name ) {
					panels.push( heroPanel( attributes, setAttributes ) );
					panels.push( heroQuotePanel( attributes, setAttributes ) );
					panels.push( partsPanel( attributes, setAttributes, name ) );
					panels.push( queryPanel( attributes, setAttributes ) );
				} else if ( 'all-reviews/featured' === name ) {
					/*
					 * The featured block has no page layout or style tokens:
					 * its Query panel already covers every attribute its
					 * renderer reads, so the design and filter panels would
					 * only repeat query fields or offer switches that cannot
					 * be saved.
					 */
					panels.push( featuredPanel( attributes, setAttributes ) );
					panels.push( partsPanel( attributes, setAttributes, name ) );
					panels.push( queryPanel( attributes, setAttributes ) );
				} else if ( 'all-reviews/summary' === name ) {
					panels.push( accentPanel( attributes, setAttributes ) );
					panels.push( partsPanel( attributes, setAttributes, name ) );
					panels.push( filtersPanel( attributes, setAttributes, false, false ) );
				} else if ( 'all-reviews/photo-submission' === name ) {
					panels.push( submissionPanel( attributes, setAttributes ) );
				}

				return el(
					Fragment,
					null,
					el( InspectorControls, null, panels ),
					el(
						'div',
						useBlockProps ? useBlockProps( { className: 'awr-block-preview' } ) : { className: 'awr-block-preview' },
						el( serverSideRender, {
							block: name,
							attributes: attributes,
							LoadingResponsePlaceholder: loadingPreview,
							EmptyResponsePlaceholder: function () {
								return emptyPreview( name );
							},
							ErrorResponsePlaceholder: errorPreview
						} )
					)
				);
			},
			save: function () {
				// Dynamic block: rendered on the server.
				return null;
			}
		} );
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.components,
	window.wp.blockEditor,
	window.wp.i18n,
	window.wp.serverSideRender
);
