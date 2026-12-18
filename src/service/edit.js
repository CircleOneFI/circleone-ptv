import { __ } from '@wordpress/i18n';
import { useState, useEffect, useMemo } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { decodeEntities } from '@wordpress/html-entities';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import ServerSideRender from '@wordpress/server-side-render';
import {
	PanelBody,
	ComboboxControl,
	ToggleControl,
	SelectControl,
	CheckboxControl,
	Spinner,
	Notice,
	Placeholder,
	Button,
	Flex,
	FlexItem,
} from '@wordpress/components';
import { institution } from '@wordpress/icons';

const DEFAULT_ORDER = [ 'EService', 'WebPage', 'TelephoneService', 'PrintableForm', 'ServiceLocation' ];

const CHANNEL_TYPES = [
	{ value: 'ServiceLocation', label: __( 'Palvelupaikat', 'circleone-ptv' ) },
	{ value: 'EService', label: __( 'Verkkoasiointi', 'circleone-ptv' ) },
	{ value: 'WebPage', label: __( 'Verkkosivut', 'circleone-ptv' ) },
	{ value: 'TelephoneService', label: __( 'Puhelinasiointi', 'circleone-ptv' ) },
	{ value: 'PrintableForm', label: __( 'Tulostettavat lomakkeet', 'circleone-ptv' ) },
];

/**
 * Search synced PTV services through the core REST endpoint of the hidden CPT.
 */
function useServiceSearch( search, selectedId ) {
	const [ options, setOptions ] = useState( [] );
	const [ loading, setLoading ] = useState( false );
	const [ error, setError ] = useState( null );

	useEffect( () => {
		let cancelled = false;
		setLoading( true );
		setError( null );
		const query = {
			per_page: 50,
			orderby: 'title',
			order: 'asc',
			_fields: 'id,title,slug,meta',
		};
		if ( search ) {
			query.search = search;
		}
		apiFetch( { path: addQueryArgs( '/wp/v2/ptv-services', query ) } )
			.then( ( posts ) => {
				if ( cancelled ) {
					return;
				}
				// post_name equals the PTV content id, so slug works even when meta is not exposed.
				const mapped = posts
					.map( ( post ) => ( {
						value: post.meta?._ptv_content_id || post.slug || '',
						label: `${ decodeEntities( post.title?.rendered || '' ) } (${ post.meta?._ptv_type || '' })`.replace( ' ()', '' ),
					} ) )
					.filter( ( o ) => o.value );
				setOptions( mapped );
			} )
			.catch( ( e ) => {
				if ( ! cancelled ) {
					setError( e?.message || __( 'Haku epäonnistui.', 'circleone-ptv' ) );
				}
			} )
			.finally( () => {
				if ( ! cancelled ) {
					setLoading( false );
				}
			} );
		return () => {
			cancelled = true;
		};
	}, [ search ] );

	// Make sure the selected value is always present as an option so the label shows.
	const [ selectedOption, setSelectedOption ] = useState( null );
	useEffect( () => {
		if ( ! selectedId ) {
			setSelectedOption( null );
			return;
		}
		const found = options.find( ( o ) => o.value === selectedId );
		if ( found ) {
			setSelectedOption( found );
			return;
		}
		if ( selectedOption?.value === selectedId ) {
			return;
		}
		apiFetch( {
			// post_name equals the PTV content id, so slug is an exact lookup.
			path: addQueryArgs( '/wp/v2/ptv-services', {
				per_page: 1,
				slug: selectedId,
				_fields: 'id,title,slug,meta',
			} ),
		} )
			.then( ( posts ) => {
				const post = posts.find( ( p ) => p.meta?._ptv_content_id === selectedId || p.slug === selectedId );
				setSelectedOption( {
					value: selectedId,
					label: post ? decodeEntities( post.title?.rendered || '' ) : `${ selectedId } (${ __( 'ei synkronoitu', 'circleone-ptv' ) })`,
				} );
			} )
			.catch( () => setSelectedOption( { value: selectedId, label: selectedId } ) );
	}, [ selectedId, options ] );

	const merged = useMemo( () => {
		if ( selectedOption && ! options.some( ( o ) => o.value === selectedOption.value ) ) {
			return [ selectedOption, ...options ];
		}
		return options;
	}, [ options, selectedOption ] );

	return { options: merged, loading, error };
}

export default function Edit( { attributes, setAttributes } ) {
	const [ search, setSearch ] = useState( '' );
	const { options, loading, error } = useServiceSearch( search, attributes.serviceId );
	const blockProps = useBlockProps();

	const toggle = ( key ) => ( value ) => setAttributes( { [ key ]: value } );

	const toggleInList = ( key, type ) => ( checked ) => {
		const current = attributes[ key ] || [];
		setAttributes( {
			[ key ]: checked
				? [ ...new Set( [ ...current, type ] ) ]
				: current.filter( ( t ) => t !== type ),
		} );
	};
	const toggleChannelType = ( type ) => toggleInList( 'channelTypes', type );

	// Ordered group list: configured order first, then any type left out.
	const order = [ ...new Set( [ ...( attributes.channelTypeOrder || [] ), ...DEFAULT_ORDER ] ) ].filter( ( t ) => DEFAULT_ORDER.includes( t ) );
	const moveType = ( index, delta ) => {
		const next = [ ...order ];
		const target = index + delta;
		if ( target < 0 || target >= next.length ) {
			return;
		}
		[ next[ index ], next[ target ] ] = [ next[ target ], next[ index ] ];
		setAttributes( { channelTypeOrder: next } );
	};
	const labelOf = ( type ) => ( CHANNEL_TYPES.find( ( t ) => t.value === type ) || {} ).label || type;

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Palvelu', 'circleone-ptv' ) } initialOpen>
					<ComboboxControl
						label={ __( 'Valitse palvelu', 'circleone-ptv' ) }
						help={ __( 'Vain synkronoidut palvelut ovat valittavissa. Kirjoita hakeaksesi nimellä.', 'circleone-ptv' ) }
						value={ attributes.serviceId }
						options={ options }
						onFilterValueChange={ setSearch }
						onChange={ ( value ) => setAttributes( { serviceId: value || '' } ) }
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
					{ loading && <Spinner /> }
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					<p className="description">
						{ __( 'Kieli seuraa sivun kieltä (Polylang) tai sivuston kieltä. Puuttuvat kieliversiot konekäännetään synkronoinnissa, jos Polylang Pron konekäännös on käytössä.', 'circleone-ptv' ) }
					</p>
				</PanelBody>

				<PanelBody title={ __( 'Palvelun tiedot', 'circleone-ptv' ) } initialOpen={ false }>
					<ToggleControl label={ __( 'Nimi', 'circleone-ptv' ) } checked={ attributes.showTitle } onChange={ toggle( 'showTitle' ) } __nextHasNoMarginBottom />
					{ attributes.showTitle && (
						<SelectControl
							label={ __( 'Otsikkotaso', 'circleone-ptv' ) }
							value={ String( attributes.headingLevel ) }
							options={ [ 1, 2, 3, 4 ].map( ( n ) => ( { value: String( n ), label: `H${ n }` } ) ) }
							onChange={ ( value ) => setAttributes( { headingLevel: Number( value ) } ) }
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					) }
					<ToggleControl label={ __( 'Tiivistelmä', 'circleone-ptv' ) } checked={ attributes.showSummary } onChange={ toggle( 'showSummary' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Kuvaus', 'circleone-ptv' ) } checked={ attributes.showDescription } onChange={ toggle( 'showDescription' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Toimi näin', 'circleone-ptv' ) } checked={ attributes.showUserInstructions } onChange={ toggle( 'showUserInstructions' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Kenelle ja millä ehdoin', 'circleone-ptv' ) } checked={ attributes.showConditions } onChange={ toggle( 'showConditions' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Maksullisuus', 'circleone-ptv' ) } checked={ attributes.showCharge } onChange={ toggle( 'showCharge' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Lainsäädäntö', 'circleone-ptv' ) } checked={ attributes.showLegislation } onChange={ toggle( 'showLegislation' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Vastuuorganisaatio ja tuottajat', 'circleone-ptv' ) } checked={ attributes.showOrganization } onChange={ toggle( 'showOrganization' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Palvelukielet', 'circleone-ptv' ) } checked={ attributes.showServiceLanguages } onChange={ toggle( 'showServiceLanguages' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Alue', 'circleone-ptv' ) } checked={ attributes.showArea } onChange={ toggle( 'showArea' ) } __nextHasNoMarginBottom />
					<ToggleControl label={ __( 'Päivityspäivä', 'circleone-ptv' ) } checked={ attributes.showUpdatedAt } onChange={ toggle( 'showUpdatedAt' ) } __nextHasNoMarginBottom />
				</PanelBody>

				<PanelBody title={ __( 'Asiointikanavat', 'circleone-ptv' ) } initialOpen={ false }>
					<ToggleControl label={ __( 'Näytä asiointikanavat', 'circleone-ptv' ) } checked={ attributes.showChannels } onChange={ toggle( 'showChannels' ) } __nextHasNoMarginBottom />
					{ attributes.showChannels && (
						<>
							{ CHANNEL_TYPES.map( ( type ) => (
								<CheckboxControl
									key={ type.value }
									label={ type.label }
									checked={ ( attributes.channelTypes || [] ).includes( type.value ) }
									onChange={ toggleChannelType( type.value ) }
									__nextHasNoMarginBottom
								/>
							) ) }
							<p className="description" style={ { marginTop: '12px' } }>
								{ __( 'Ryhmien järjestys:', 'circleone-ptv' ) }
							</p>
							{ order.map( ( type, index ) => (
								<Flex key={ 'order-' + type } justify="space-between" style={ { marginBottom: '4px' } }>
									<FlexItem>{ index + 1 }. { labelOf( type ) }</FlexItem>
									<FlexItem>
										<Button size="small" variant="tertiary" disabled={ index === 0 } onClick={ () => moveType( index, -1 ) } label={ __( 'Siirrä ylös', 'circleone-ptv' ) }>▲</Button>
										<Button size="small" variant="tertiary" disabled={ index === order.length - 1 } onClick={ () => moveType( index, 1 ) } label={ __( 'Siirrä alas', 'circleone-ptv' ) }>▼</Button>
									</FlexItem>
								</Flex>
							) ) }
							<p className="description" style={ { marginTop: '12px' } }>
								{ __( 'Näytä haitarina (avattava otsikko, ei JavaScriptiä):', 'circleone-ptv' ) }
							</p>
							{ CHANNEL_TYPES.map( ( type ) => (
								<CheckboxControl
									key={ 'acc-' + type.value }
									label={ type.label }
									checked={ ( attributes.accordionChannelTypes || [] ).includes( type.value ) }
									onChange={ toggleInList( 'accordionChannelTypes', type.value ) }
									__nextHasNoMarginBottom
								/>
							) ) }
							<ToggleControl
								label={ __( 'Vain yksi auki kerrallaan', 'circleone-ptv' ) }
								help={ __( 'Muut saman ryhmän kortit sulkeutuvat, kun yksi avataan (selaimen oma toiminto, ei JavaScriptiä).', 'circleone-ptv' ) }
								checked={ attributes.accordionExclusive }
								onChange={ toggle( 'accordionExclusive' ) }
								__nextHasNoMarginBottom
							/>
							<ToggleControl label={ __( 'Palveluajat', 'circleone-ptv' ) } checked={ attributes.showServiceHours } onChange={ toggle( 'showServiceHours' ) } __nextHasNoMarginBottom />
							<ToggleControl label={ __( 'Kanavan kuvausteksti', 'circleone-ptv' ) } checked={ attributes.showChannelDescription } onChange={ toggle( 'showChannelDescription' ) } __nextHasNoMarginBottom />
						</>
					) }
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				{ attributes.serviceId ? (
					<ServerSideRender block="ptv/service" attributes={ attributes } />
				) : (
					<Placeholder
						icon={ institution }
						label={ __( 'PTV-palvelu', 'circleone-ptv' ) }
						instructions={ __( 'Valitse näytettävä palvelu lohkon asetuksista oikealta.', 'circleone-ptv' ) }
					/>
				) }
			</div>
		</>
	);
}
