import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Empty,
	Input,
	Modal,
	Select,
	Table,
	Typography,
	message,
} from 'antd';
import { PlusOutlined } from '@ant-design/icons';
import { api } from './api';
import { downloadCsv } from './csv';
import PageHeader from './PageHeader';
import StatusTag, { statuses } from './StatusTag';

const PER_PAGE = 20;

export const shortcode = ( id ) => `[pressprimer_flashcards_deck id="${ id }"]`;

/**
 * All decks the user can manage.
 *
 * @param {Object}   props
 * @param {Function} props.onOpen Open a deck by id.
 */
export default function DeckList( { onOpen } ) {
	const [ typed, setTyped ] = useState( '' );
	const [ filters, setFilters ] = useState( {
		search: '',
		status: '',
		page: 1,
	} );
	const [ decks, setDecks ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ failed, setFailed ] = useState( '' );
	const [ title, setTitle ] = useState( null );
	const [ creating, setCreating ] = useState( false );
	const latest = useRef( 0 );
	const [ modal, modalHolder ] = Modal.useModal();

	const load = useCallback( async () => {
		const request = ++latest.current;

		setLoading( true );

		try {
			const query = new URLSearchParams( {
				...filters,
				per_page: PER_PAGE,
			} );
			const data = await api( `/decks?${ query }` );

			// A slower, older request must not replace newer results.
			if ( request !== latest.current ) {
				return;
			}

			// The last deck on a page was deleted.
			if ( ! data.items.length && filters.page > 1 ) {
				setFilters( { ...filters, page: filters.page - 1 } );
				return;
			}

			setDecks( data );
			setFailed( '' );
		} catch ( error ) {
			if ( request === latest.current ) {
				setFailed( error.message );
			}
		}

		if ( request === latest.current ) {
			setLoading( false );
		}
	}, [ filters ] );

	useEffect( () => {
		load();
	}, [ load ] );

	useEffect( () => {
		const timer = setTimeout(
			() =>
				setFilters( ( now ) =>
					now.search === typed.trim()
						? now
						: { ...now, search: typed.trim(), page: 1 }
				),
			300
		);

		return () => clearTimeout( timer );
	}, [ typed ] );

	const create = async () => {
		if ( ! title.trim() || creating ) {
			return;
		}

		setCreating( true );

		try {
			onOpen( ( await api( '/decks', 'POST', { title } ) ).id );
		} catch ( error ) {
			message.error( error.message );
			setCreating( false );
		}
	};

	const exportDeck = async ( id ) => {
		try {
			downloadCsv( await api( `/decks/${ id }` ) );
		} catch ( error ) {
			message.error( error.message );
		}
	};

	const remove = ( deck ) =>
		modal.confirm( {
			title: sprintf(
				/* translators: %s: deck title */
				__( 'Delete “%s”?', 'pressprimer-flashcards' ),
				deck.title
			),
			content: __(
				'This deletes its cards and every learner’s progress on them. You can’t undo this.',
				'pressprimer-flashcards'
			),
			okText: __( 'Delete deck', 'pressprimer-flashcards' ),
			cancelText: __( 'Cancel', 'pressprimer-flashcards' ),
			okButtonProps: { danger: true },
			onOk: async () => {
				try {
					await api( `/decks/${ deck.id }`, 'DELETE' );
					message.success(
						__( 'Deck deleted.', 'pressprimer-flashcards' )
					);
				} catch ( error ) {
					message.error( error.message );
				}
				load();
			},
		} );

	const filtered = filters.search || filters.status;
	const first = decks && ! decks.total && ! filtered;
	const add = (
		<Button
			type="primary"
			size="large"
			icon={ <PlusOutlined aria-hidden="true" /> }
			onClick={ () => setTitle( '' ) }
		>
			{ __( 'New deck', 'pressprimer-flashcards' ) }
		</Button>
	);

	const columns = [
		{
			title: __( 'Deck', 'pressprimer-flashcards' ),
			key: 'title',
			render: ( deck ) => (
				<Button
					type="link"
					className="pressprimer-flashcards-deck-link"
					onClick={ () => onOpen( deck.id ) }
				>
					{ deck.title }
				</Button>
			),
		},
		{
			title: __( 'Status', 'pressprimer-flashcards' ),
			key: 'status',
			render: ( deck ) => <StatusTag status={ deck.status } />,
		},
		{
			title: __( 'Cards', 'pressprimer-flashcards' ),
			dataIndex: 'card_count',
			align: 'end',
		},
		window.pressprimer_flashcards_admin.showAuthors && {
			title: __( 'Author', 'pressprimer-flashcards' ),
			dataIndex: 'author',
			responsive: [ 'lg' ],
		},
		{
			title: __( 'Updated', 'pressprimer-flashcards' ),
			dataIndex: 'updated',
			responsive: [ 'lg' ],
		},
		{
			title: __( 'Shortcode', 'pressprimer-flashcards' ),
			key: 'shortcode',
			responsive: [ 'xl' ],
			render: ( deck ) => (
				<Typography.Text code copyable>
					{ shortcode( deck.id ) }
				</Typography.Text>
			),
		},
		{
			title: __( 'Actions', 'pressprimer-flashcards' ),
			key: 'actions',
			render: ( deck ) => (
				<div className="pressprimer-flashcards-actions">
					<Button size="small" onClick={ () => onOpen( deck.id ) }>
						{ __( 'Edit', 'pressprimer-flashcards' ) }
					</Button>
					<Button
						size="small"
						disabled={ ! deck.card_count }
						onClick={ () => exportDeck( deck.id ) }
					>
						{ __( 'Export CSV', 'pressprimer-flashcards' ) }
					</Button>
					<Button
						size="small"
						danger
						onClick={ () => remove( deck ) }
					>
						{ __( 'Delete', 'pressprimer-flashcards' ) }
					</Button>
				</div>
			),
		},
	].filter( Boolean );

	return (
		<>
			{ modalHolder }
			<PageHeader
				title={ __( 'Flashcard decks', 'pressprimer-flashcards' ) }
				text={ __(
					'Build decks, then place them on any page with a block or shortcode.',
					'pressprimer-flashcards'
				) }
			>
				{ ! first && add }
			</PageHeader>

			{ failed && (
				<div className="pressprimer-flashcards-panel" role="alert">
					<p>{ failed }</p>
					<Button onClick={ load }>
						{ __( 'Try again', 'pressprimer-flashcards' ) }
					</Button>
				</div>
			) }

			{ ! failed && first && (
				<div className="pressprimer-flashcards-panel">
					<Empty
						image={ Empty.PRESENTED_IMAGE_SIMPLE }
						description={ __(
							'No decks yet. Create one, then type, paste or import your cards.',
							'pressprimer-flashcards'
						) }
					>
						{ add }
					</Empty>
				</div>
			) }

			{ ! failed && ! first && (
				<div className="pressprimer-flashcards-panel">
					<div className="pressprimer-flashcards-filters">
						<Input.Search
							allowClear
							value={ typed }
							onChange={ ( event ) =>
								setTyped( event.target.value )
							}
							placeholder={ __(
								'Search decks',
								'pressprimer-flashcards'
							) }
							aria-label={ __(
								'Search decks',
								'pressprimer-flashcards'
							) }
						/>
						<Select
							value={ filters.status }
							aria-label={ __(
								'Status',
								'pressprimer-flashcards'
							) }
							onChange={ ( status ) =>
								setFilters( { ...filters, status, page: 1 } )
							}
							options={ [
								{
									value: '',
									label: __(
										'All statuses',
										'pressprimer-flashcards'
									),
								},
								...statuses().map( ( { value, label } ) => ( {
									value,
									label,
								} ) ),
							] }
						/>
					</div>
					<Table
						rowKey="id"
						columns={ columns }
						dataSource={ decks ? decks.items : [] }
						loading={ loading }
						scroll={ { x: 'max-content' } }
						locale={ {
							emptyText: loading
								? ' '
								: __(
										'No decks match.',
										'pressprimer-flashcards'
								  ),
						} }
						pagination={ {
							current: filters.page,
							pageSize: PER_PAGE,
							total: decks ? decks.total : 0,
							hideOnSinglePage: true,
							showSizeChanger: false,
							onChange: ( page ) =>
								setFilters( { ...filters, page } ),
						} }
					/>
				</div>
			) }

			<Modal
				open={ title !== null }
				title={ __( 'New deck', 'pressprimer-flashcards' ) }
				okText={ __( 'Create deck', 'pressprimer-flashcards' ) }
				cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
				okButtonProps={ {
					disabled: ! ( title || '' ).trim(),
					loading: creating,
				} }
				onOk={ create }
				onCancel={ () => setTitle( null ) }
				destroyOnClose
				afterOpenChange={ () =>
					document
						.getElementById( 'pressprimer-flashcards-new-title' )
						?.focus()
				}
			>
				<label htmlFor="pressprimer-flashcards-new-title">
					{ __( 'Title', 'pressprimer-flashcards' ) }
				</label>
				<Input
					id="pressprimer-flashcards-new-title"
					maxLength={ 200 }
					value={ title || '' }
					onChange={ ( event ) => setTitle( event.target.value ) }
					onPressEnter={ create }
				/>
			</Modal>
		</>
	);
}
