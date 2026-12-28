import { __ } from '@wordpress/i18n';
import { Alert, Switch } from 'antd';
import { WarningOutlined } from '@ant-design/icons';

/**
 * Advanced settings, the same as in the other PressPrimer plugins.
 *
 * @param {Object}   props
 * @param {Object}   props.settings Settings.
 * @param {Function} props.onChange Change settings, to be saved later.
 */
export default function AdvancedTab( { settings, onChange } ) {
	return (
		<div className="pressprimer-flashcards-danger">
			<h3>
				<WarningOutlined aria-hidden="true" />{ ' ' }
				{ __( 'Danger Zone', 'pressprimer-flashcards' ) }
			</h3>
			<p>
				{ __(
					'These settings can result in permanent data loss. Use with caution.',
					'pressprimer-flashcards'
				) }
			</p>
			<label htmlFor="pressprimer-flashcards-remove-data">
				{ __( 'Remove Data on Uninstall', 'pressprimer-flashcards' ) }
			</label>
			<div className="pressprimer-flashcards-inline">
				<Switch
					id="pressprimer-flashcards-remove-data"
					checked={ settings.remove_data_on_uninstall }
					onChange={ ( value ) =>
						onChange( { remove_data_on_uninstall: value } )
					}
				/>
				<span>
					{ __(
						'Remove all plugin data when uninstalling',
						'pressprimer-flashcards'
					) }
				</span>
			</div>
			<Alert
				type="warning"
				showIcon
				icon={ <WarningOutlined aria-hidden="true" /> }
				message={ __( 'Warning', 'pressprimer-flashcards' ) }
				description={
					<>
						<p>
							{ __(
								'If enabled, uninstalling this plugin will permanently delete:',
								'pressprimer-flashcards'
							) }
						</p>
						<ul>
							<li>
								{ __( 'All decks', 'pressprimer-flashcards' ) }
							</li>
							<li>
								{ __(
									'All cards, categories and tags',
									'pressprimer-flashcards'
								) }
							</li>
							<li>
								{ __(
									'All learner progress and study activity',
									'pressprimer-flashcards'
								) }
							</li>
							<li>
								{ __(
									'All plugin settings, including API keys',
									'pressprimer-flashcards'
								) }
							</li>
						</ul>
						<strong>
							{ __(
								'This action cannot be undone!',
								'pressprimer-flashcards'
							) }
						</strong>
					</>
				}
			/>
			<p>
				{ __(
					'By default, data is preserved when you uninstall the plugin to prevent accidental data loss. Only enable this if you are certain you want to completely remove all data.',
					'pressprimer-flashcards'
				) }
			</p>
		</div>
	);
}
