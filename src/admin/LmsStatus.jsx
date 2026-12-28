import { __, sprintf } from '@wordpress/i18n';
import { Alert, Descriptions, Tag } from 'antd';
import { CheckCircleOutlined } from '@ant-design/icons';
import { boot } from './api';

/**
 * Plugins this one works with and whether each is running, laid out like
 * PressPrimer Quiz's.
 */
export default function LmsStatus() {
	const [ quiz, ...lms ] = JSON.parse( boot.integrations );

	return (
		<>
			<h3 className="pressprimer-flashcards-next">
				{ __( 'LMS Integrations', 'pressprimer-flashcards' ) }
			</h3>
			<p>
				{ __(
					'Add a deck to a lesson and let studying it complete the lesson. Open a lesson and look for the PressPrimer Flashcards box.',
					'pressprimer-flashcards'
				) }
			</p>
			{ lms.map( ( plugin ) => (
				<Plugin
					key={ plugin.name }
					plugin={ plugin }
					missing={ sprintf(
						/* translators: %s: plugin name, such as LearnDash */
						__(
							'Install and activate %s to add decks to its lessons.',
							'pressprimer-flashcards'
						),
						plugin.name
					) }
				/>
			) ) }
			<h3 className="pressprimer-flashcards-next">
				{ __( 'PressPrimer Plugins', 'pressprimer-flashcards' ) }
			</h3>
			<Plugin
				plugin={ quiz }
				missing={ __(
					'Install and activate PressPrimer Quiz to turn question banks into decks.',
					'pressprimer-flashcards'
				) }
			/>
		</>
	);
}

function Plugin( { plugin: { name, value, ok }, missing } ) {
	return (
		<div className="pressprimer-flashcards-integration">
			<strong>{ name }</strong>
			{ ok ? (
				<Descriptions column={ 1 } size="small">
					<Descriptions.Item
						label={ __( 'Status', 'pressprimer-flashcards' ) }
					>
						<Tag
							color="success"
							icon={ <CheckCircleOutlined aria-hidden="true" /> }
						>
							{ __( 'Active', 'pressprimer-flashcards' ) }
						</Tag>
					</Descriptions.Item>
					<Descriptions.Item
						label={ __( 'Version', 'pressprimer-flashcards' ) }
					>
						{ value }
					</Descriptions.Item>
					<Descriptions.Item
						label={ __( 'Integration', 'pressprimer-flashcards' ) }
					>
						<Tag color="blue">
							{ __( 'Working', 'pressprimer-flashcards' ) }
						</Tag>
					</Descriptions.Item>
				</Descriptions>
			) : (
				<Alert
					type="info"
					showIcon
					message={ sprintf(
						/* translators: %s: plugin name, such as LearnDash */
						__( '%s Not Detected', 'pressprimer-flashcards' ),
						name
					) }
					description={ missing }
				/>
			) }
		</div>
	);
}
