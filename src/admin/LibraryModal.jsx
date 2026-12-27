import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Alert, Input, Modal, Select, Table } from 'antd';
import { api } from './api';
import { toPlain } from './text';

const PER_PAGE = 10;

/**
 * Choose cards from the library to put in a deck.
 *
 * @param {Object}   props
 * @param {Set}      props.existing Ids already in the deck.
 * @param {Object}   props.terms    Categories and tags to filter by.
 * @param {Function} props.onAdd    Called with the chosen cards.
 * @param {Function} props.onClose  Close the window.
 */
export default function LibraryModal( { existing, terms, onAdd, onClose } ) {
	const [ query, setQuery ] = useState( { search: '', page: 1 } );
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ chosen, setChosen ] = useState( [] );
	const latest = useRef( 0 );

	useEffect( () => {
		const request = ++latest.current;
		const wait = setTimeout(
			() => {
				const values = Object.entries( {
					...query,
					per_page: PER_PAGE,
				} ).filter( ( [ , value ] ) => value );

				api( `/cards?${ new URLSearchParams( values ) }` ).then(
					( result ) => {
						if ( request === latest.current ) {
							setData( result );
							setFailed( '' );
						}
					},
					( error ) =>
						request === latest.current && setFailed( error.message )
				);
			},
			query.search ? 250 : 0
		);

		return () => clearTimeout( wait );
	}, [ query ] );

	const filter = ( values ) => setQuery( { ...query, ...values, page: 1 } );
	const text = ( html ) =>
		toPlain( html ) || __( '(image)', 'pressprimer-flashcards' );

	return (
		<Modal
			open
			width={ 860 }
			title={ __( 'Add from Library', 'pressprimer-flashcards' ) }
			okText={
				chosen.length
					? sprintf(
							/* translators: %d: number of cards */
							_n(
								'Add %d card',
								'Add %d cards',
								chosen.length,
								'pressprimer-flashcards'
							),
							chosen.length
					  )
					: __( 'Add cards', 'pressprimer-flashcards' )
			}
			cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
			okButtonProps={ { disabled: ! chosen.length } }
			onOk={ () => {
				onAdd( chosen );
				onClose();
			} }
			onCancel={ onClose }
		>
			<p>
				{ __(
					'A card can be in several decks. When you change it, every deck shows the change.',
					'pressprimer-flashcards'
				) }
			</p>
			<div className="pressprimer-flashcards-filters">
				<Input.Search
					allowClear
					value={ query.search }
					placeholder={ __(
						'Search cards',
						'pressprimer-flashcards'
					) }
					aria-label={ __(
						'Search cards',
						'pressprimer-flashcards'
					) }
					onChange={ ( event ) =>
						filter( { search: event.target.value } )
					}
				/>
				<Select
					allowClear
					showSearch
					optionFilterProp="label"
					value={ query.category }
					placeholder={ __(
						'All categories',
						'pressprimer-flashcards'
					) }
					aria-label={ __(
						'Filter by category',
						'pressprimer-flashcards'
					) }
					options={ terms.categories.map( ( { id, path } ) => ( {
						value: id,
						label: path,
					} ) ) }
					onChange={ ( category ) => filter( { category } ) }
				/>
				<Select
					allowClear
					showSearch
					optionFilterProp="label"
					value={ query.tag }
					placeholder={ __( 'All tags', 'pressprimer-flashcards' ) }
					aria-label={ __(
						'Filter by tag',
						'pressprimer-flashcards'
					) }
					options={ terms.tags.map( ( { id, name } ) => ( {
						value: id,
						label: name,
					} ) ) }
					onChange={ ( tag ) => filter( { tag } ) }
				/>
			</div>
			{ failed && <Alert type="error" showIcon message={ failed } /> }
			<Table
				rowKey="id"
				size="small"
				loading={ ! data && ! failed }
				dataSource={ data?.items || [] }
				locale={ {
					emptyText: data
						? __( 'No cards found.', 'pressprimer-flashcards' )
						: ' ',
				} }
				rowSelection={ {
					preserveSelectedRowKeys: true,
					selectedRowKeys: chosen.map( ( { id } ) => id ),
					onChange: ( ids, rows ) => setChosen( rows ),
					getCheckboxProps: ( card ) => ( {
						disabled: existing.has( card.id ),
						'aria-label': text( card.front ),
					} ),
				} }
				pagination={ {
					current: query.page,
					pageSize: PER_PAGE,
					total: data?.total || 0,
					hideOnSinglePage: true,
					showSizeChanger: false,
					onChange: ( page ) => setQuery( { ...query, page } ),
				} }
				columns={ [
					{
						title: __( 'Front', 'pressprimer-flashcards' ),
						key: 'front',
						render: ( card ) => text( card.front ),
					},
					{
						title: __( 'Back', 'pressprimer-flashcards' ),
						key: 'back',
						render: ( card ) => text( card.back ),
					},
					{
						title: __( 'Decks', 'pressprimer-flashcards' ),
						key: 'decks',
						render: ( card ) =>
							existing.has( card.id )
								? __( 'In this deck', 'pressprimer-flashcards' )
								: card.in_decks
										.map( ( { title } ) => title )
										.join( ', ' ) || '-',
					},
				] }
			/>
		</Modal>
	);
}
