import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Alert,
	Button,
	Checkbox,
	Input,
	Modal,
	Select,
	Tabs,
	Upload,
} from 'antd';
import { UploadOutlined } from '@ant-design/icons';
import { SEPARATORS, linesToCards } from './csv';
import { readCards } from './files';
import { toPlain } from './text';

const SHOWN = 50;
const MAX_FILE = 10 * 1024 * 1024;

const separatorName = ( separator ) =>
	( {
		'\t': __( 'Tab', 'pressprimer-flashcards' ),
		'|': __( 'Bar |', 'pressprimer-flashcards' ),
		' – ': __( 'Long dash with spaces', 'pressprimer-flashcards' ),
		' - ': __( 'Hyphen with spaces -', 'pressprimer-flashcards' ),
		'=': __( 'Equals sign =', 'pressprimer-flashcards' ),
		';': __( 'Semicolon ;', 'pressprimer-flashcards' ),
		': ': __( 'Colon :', 'pressprimer-flashcards' ),
		',': __( 'Comma ,', 'pressprimer-flashcards' ),
	} )[ separator ];

/**
 * Add many cards from a pasted list or a file, after a look at them.
 *
 * @param {Object}   props
 * @param {Object[]} props.existing Cards already in the deck.
 * @param {Function} props.onAdd    Puts cards in the deck. Also gets the deck's details, if the file has them.
 * @param {Function} props.onClose  Close the window.
 */
export default function AddManyModal( { existing, onAdd, onClose } ) {
	const [ tab, setTab ] = useState( 'paste' );
	const [ text, setText ] = useState( '' );
	const [ separator, setSeparator ] = useState( '' );
	const [ file, setFile ] = useState( null );
	const [ problem, setProblem ] = useState( '' );
	const [ skipKnown, setSkipKnown ] = useState( true );

	const found = useMemo( () => {
		if ( tab === 'file' ) {
			return file ? file.found : { cards: [], skipped: 0 };
		}

		return linesToCards( text, separator );
	}, [ tab, text, separator, file ] );

	const known = useMemo(
		() =>
			new Set(
				existing.map( ( { front } ) => toPlain( front ) || front )
			),
		[ existing ]
	);
	const repeats = found.cards.filter( ( { front } ) =>
		known.has( toPlain( front ) || front )
	);
	const cards = skipKnown
		? found.cards.filter( ( card ) => ! repeats.includes( card ) )
		: found.cards;

	const readFile = async ( chosen ) => {
		setProblem( '' );
		setFile( null );

		if ( chosen.size > MAX_FILE ) {
			setProblem(
				__(
					'This file is larger than 10 MB. Split it into smaller files.',
					'pressprimer-flashcards'
				)
			);
			return;
		}

		const result = readCards( await chosen.arrayBuffer() );

		if ( ! result.cards.length ) {
			setProblem(
				__(
					'No cards found. Choose a JSON or XML file exported from this plugin, or a CSV file with a column for the front and one for the back.',
					'pressprimer-flashcards'
				)
			);
			return;
		}

		setFile( { name: chosen.name, found: result } );
	};

	const add = () => {
		onAdd( cards, tab === 'file' ? file.found.deck : undefined );
		onClose();
	};

	return (
		<Modal
			open
			width={ 760 }
			title={ __( 'Add Many Cards', 'pressprimer-flashcards' ) }
			okText={
				cards.length
					? sprintf(
							/* translators: %d: number of cards */
							_n(
								'Add %d card',
								'Add %d cards',
								cards.length,
								'pressprimer-flashcards'
							),
							cards.length
					  )
					: __( 'Add cards', 'pressprimer-flashcards' )
			}
			cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
			okButtonProps={ { disabled: ! cards.length } }
			maskClosable={ false }
			onOk={ add }
			onCancel={ onClose }
			afterOpenChange={ () =>
				document
					.getElementById( 'pressprimer-flashcards-paste' )
					?.focus()
			}
		>
			<Tabs
				activeKey={ tab }
				onChange={ setTab }
				items={ [
					{
						key: 'paste',
						label: __( 'Paste a list', 'pressprimer-flashcards' ),
						children: (
							<>
								<label htmlFor="pressprimer-flashcards-paste">
									{ __(
										'One card per line, with the front and back separated by a tab, dash, equals sign or similar.',
										'pressprimer-flashcards'
									) }
								</label>
								<Input.TextArea
									id="pressprimer-flashcards-paste"
									rows={ 7 }
									value={ text }
									placeholder={ [
										__(
											'Paris - Capital of France',
											'pressprimer-flashcards'
										),
										__(
											'Tokyo - Capital of Japan',
											'pressprimer-flashcards'
										),
									].join( '\n' ) }
									onChange={ ( event ) =>
										setText( event.target.value )
									}
								/>
								<div className="pressprimer-flashcards-inline">
									<span>
										{ __(
											'Separator',
											'pressprimer-flashcards'
										) }
									</span>
									<Select
										value={ separator }
										aria-label={ __(
											'Separator',
											'pressprimer-flashcards'
										) }
										onChange={ setSeparator }
										options={ [
											{
												value: '',
												label: text.trim()
													? sprintf(
															/* translators: %s: separator name, such as Tab */
															__(
																'Automatic (%s)',
																'pressprimer-flashcards'
															),
															separatorName(
																linesToCards(
																	text
																).separator
															)
													  )
													: __(
															'Automatic',
															'pressprimer-flashcards'
													  ),
											},
											...SEPARATORS.map( ( value ) => ( {
												value,
												label: separatorName( value ),
											} ) ),
										] }
									/>
								</div>
							</>
						),
					},
					{
						key: 'file',
						label: __( 'Import a file', 'pressprimer-flashcards' ),
						children: (
							<>
								<p>
									{ __(
										'Choose a deck exported as JSON or XML, or a CSV file. In a CSV file, name the columns front and back, and explanation, categories and tags if you use them. Without names, the first column is the front and the second is the back.',
										'pressprimer-flashcards'
									) }
								</p>
								<Upload
									accept=".json,.xml,.csv,.tsv,.txt"
									showUploadList={ false }
									beforeUpload={ ( chosen ) => {
										readFile( chosen );
										return false;
									} }
								>
									<Button
										icon={
											<UploadOutlined aria-hidden="true" />
										}
									>
										{ __(
											'Choose a file',
											'pressprimer-flashcards'
										) }
									</Button>
								</Upload>{ ' ' }
								{ file && <span>{ file.name }</span> }
								{ problem && (
									<Alert
										type="error"
										showIcon
										message={ problem }
										style={ { marginTop: 12 } }
									/>
								) }
							</>
						),
					},
				] }
			/>

			{ found.skipped > 0 && ( tab === 'paste' || file ) && (
				<Alert
					type="warning"
					showIcon
					message={ sprintf(
						/* translators: %d: number of lines */
						_n(
							'%d line is missing a front or back and will be left out.',
							'%d lines are missing a front or back and will be left out.',
							found.skipped,
							'pressprimer-flashcards'
						),
						found.skipped
					) }
				/>
			) }
			{ repeats.length > 0 && (
				<Checkbox
					checked={ skipKnown }
					onChange={ ( event ) =>
						setSkipKnown( event.target.checked )
					}
					style={ { marginTop: 12 } }
				>
					{ sprintf(
						/* translators: %d: number of cards */
						_n(
							'Leave out %d card whose front is already in this deck',
							'Leave out %d cards whose fronts are already in this deck',
							repeats.length,
							'pressprimer-flashcards'
						),
						repeats.length
					) }
				</Checkbox>
			) }
			{ cards.length > 0 && (
				<div className="pressprimer-flashcards-found">
					<table>
						<thead>
							<tr>
								<th>
									{ __( 'Front', 'pressprimer-flashcards' ) }
								</th>
								<th>
									{ __( 'Back', 'pressprimer-flashcards' ) }
								</th>
								<th>
									{ __( 'Tags', 'pressprimer-flashcards' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ cards.slice( 0, SHOWN ).map( ( card, index ) => (
								<tr key={ index }>
									{ [ 'front', 'back' ].map( ( side ) => (
										<td key={ side }>
											{ toPlain( card[ side ] ) ||
												__(
													'(image)',
													'pressprimer-flashcards'
												) }
										</td>
									) ) }
									<td>{ card.tags.join( ', ' ) }</td>
								</tr>
							) ) }
						</tbody>
					</table>
					{ cards.length > SHOWN && (
						<p>
							{ sprintf(
								/* translators: %d: number of cards not listed */
								_n(
									'and %d more',
									'and %d more',
									cards.length - SHOWN,
									'pressprimer-flashcards'
								),
								cards.length - SHOWN
							) }
						</p>
					) }
				</div>
			) }
		</Modal>
	);
}
