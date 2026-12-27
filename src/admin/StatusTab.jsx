import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Alert, Button, Spin, Tag, message } from 'antd';
import {
	CheckCircleOutlined,
	CloseCircleOutlined,
	CopyOutlined,
	ToolOutlined,
} from '@ant-design/icons';
import { api } from './api';

/**
 * The status as plain text for support. It stays in English so support can
 * read it whatever language the site uses.
 *
 * @param {Object[]} sections Sections from the server.
 * @return {string} Text.
 */
export const statusText = ( sections ) =>
	[
		'### PressPrimer Flashcards - System Status ###',
		...sections.map( ( { name, rows } ) =>
			[
				`## ${ name }`,
				...rows.map(
					( row ) =>
						`${ row.name }: ${ row.value }${
							row.ok === false ? ' (PROBLEM)' : ''
						}`
				),
			].join( '\n' )
		),
	].join( '\n\n' );

async function copy( text ) {
	try {
		await window.navigator.clipboard.writeText( text );
	} catch ( error ) {
		// Sites without HTTPS have no clipboard access.
		const area = document.createElement( 'textarea' );

		area.value = text;
		area.style.cssText = 'position:fixed;opacity:0';
		document.body.append( area );
		area.select();
		document.execCommand( 'copy' );
		area.remove();
	}

	message.success(
		__( 'System status copied to clipboard.', 'pressprimer-flashcards' )
	);
}

export default function StatusTab() {
	const [ status, setStatus ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ repairing, setRepairing ] = useState( false );

	useEffect( () => {
		api( '/status' ).then( setStatus, ( error ) =>
			setFailed( error.message )
		);
	}, [] );

	const repair = async () => {
		setRepairing( true );

		try {
			setStatus( await api( '/status/repair', 'POST' ) );
			message.success(
				__( 'The tables were created.', 'pressprimer-flashcards' )
			);
		} catch ( error ) {
			message.error( error.message );
		}

		setRepairing( false );
	};

	if ( failed ) {
		return <Alert type="error" showIcon message={ failed } />;
	}

	if ( ! status ) {
		return <Spin />;
	}

	return (
		<>
			<div className="pressprimer-flashcards-copybar">
				<span>
					{ __(
						'Copy all diagnostic information to share with support.',
						'pressprimer-flashcards'
					) }
				</span>
				<Button
					icon={ <CopyOutlined aria-hidden="true" /> }
					onClick={ () => copy( statusText( status.sections ) ) }
				>
					{ __( 'Copy System Status', 'pressprimer-flashcards' ) }
				</Button>
			</div>
			{ status.missing_tables && (
				<Alert
					type="error"
					showIcon
					style={ { marginBottom: 24 } }
					message={ __(
						'Some database tables are missing, so decks or progress can’t be saved.',
						'pressprimer-flashcards'
					) }
					action={
						<Button
							danger
							loading={ repairing }
							icon={ <ToolOutlined aria-hidden="true" /> }
							onClick={ repair }
						>
							{ __( 'Create Tables', 'pressprimer-flashcards' ) }
						</Button>
					}
				/>
			) }
			<div className="pressprimer-flashcards-status-grid">
				{ status.sections.map( ( section ) => (
					<section key={ section.name }>
						<h3>{ section.title }</h3>
						<table>
							<tbody>
								{ section.rows.map( ( row ) => (
									<tr key={ row.name }>
										<th scope="row">{ row.label }</th>
										<td>
											{ row.value }{ ' ' }
											{ row.ok === true && (
												<Tag
													color="success"
													icon={
														<CheckCircleOutlined aria-hidden="true" />
													}
												>
													{ __(
														'OK',
														'pressprimer-flashcards'
													) }
												</Tag>
											) }
											{ row.ok === false && (
												<Tag
													color="error"
													icon={
														<CloseCircleOutlined aria-hidden="true" />
													}
												>
													{ __(
														'Problem',
														'pressprimer-flashcards'
													) }
												</Tag>
											) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</section>
				) ) }
			</div>
		</>
	);
}
