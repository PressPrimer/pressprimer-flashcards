import { registerBlockType } from '@wordpress/blocks';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, Placeholder, SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { themes } from '../../src/shared/themes';
import metadata from './block.json';

function Edit( { attributes: { theme }, setAttributes } ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody
					title={ __( 'Flashcards', 'pressprimer-flashcards' ) }
				>
					<SelectControl
						label={ __( 'Theme', 'pressprimer-flashcards' ) }
						value={ theme }
						options={ [
							{
								value: '',
								label: __(
									'Default',
									'pressprimer-flashcards'
								),
							},
							...themes(),
						] }
						onChange={ ( value ) =>
							setAttributes( { theme: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Placeholder
				icon="portfolio"
				label={ __( 'My Flashcard Decks', 'pressprimer-flashcards' ) }
				instructions={ __(
					'Each learner sees the decks they are studying and what is due.',
					'pressprimer-flashcards'
				) }
			/>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit, save: () => null } );
