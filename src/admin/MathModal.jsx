import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Input, Modal, Radio } from 'antd';
import { renderExpression } from '../shared/math';

const EXAMPLES = [
	'\\frac{a}{b}',
	'x^{2}',
	'x_{1}',
	'\\sqrt{x}',
	'\\sum_{i=1}^{n} i',
	'\\int_{a}^{b} f(x)\\,dx',
	'\\lim_{x \\to 0}',
	'\\pi',
];

/**
 * Write math in LaTeX and see it before adding it to a card.
 *
 * @param {Object}   props
 * @param {Function} props.onInsert Called with the notation and its delimiters.
 * @param {Function} props.onClose  Close the window.
 */
export default function MathModal( { onInsert, onClose } ) {
	const [ latex, setLatex ] = useState( '' );
	const [ block, setBlock ] = useState( false );
	const [ failed, setFailed ] = useState( false );
	const preview = useRef();
	const input = useRef();
	const math = latex.trim();

	useEffect( () => {
		renderExpression( math, preview.current, block ).catch( () =>
			setFailed( true )
		);
	}, [ math, block ] );

	const escaped = math
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );

	return (
		<Modal
			open
			title={ __( 'Insert Math', 'pressprimer-flashcards' ) }
			okText={ __( 'Insert', 'pressprimer-flashcards' ) }
			cancelText={ __( 'Cancel', 'pressprimer-flashcards' ) }
			okButtonProps={ { disabled: ! math } }
			onOk={ () =>
				onInsert( block ? `\\[${ escaped }\\]` : `\\(${ escaped }\\)` )
			}
			onCancel={ onClose }
			afterOpenChange={ ( open ) => open && input.current?.focus() }
		>
			<label htmlFor="pressprimer-flashcards-math">
				{ __( 'LaTeX', 'pressprimer-flashcards' ) }
			</label>
			<Input.TextArea
				ref={ input }
				id="pressprimer-flashcards-math"
				className="pressprimer-flashcards-code"
				autoSize={ { minRows: 2, maxRows: 8 } }
				value={ latex }
				placeholder="\frac{a}{b}"
				onChange={ ( event ) => setLatex( event.target.value ) }
			/>
			<div className="pressprimer-flashcards-examples">
				{ EXAMPLES.map( ( example ) => (
					<Button
						key={ example }
						size="small"
						onClick={ () => {
							setLatex( `${ latex }${ example }` );
							input.current.focus();
						} }
					>
						{ example }
					</Button>
				) ) }
			</div>
			<Radio.Group
				value={ block }
				onChange={ ( event ) => setBlock( event.target.value ) }
				options={ [
					{
						value: false,
						label: __(
							'In a line of text',
							'pressprimer-flashcards'
						),
					},
					{
						value: true,
						label: __(
							'On its own line',
							'pressprimer-flashcards'
						),
					},
				] }
			/>
			<span className="pressprimer-flashcards-label">
				{ __( 'Preview', 'pressprimer-flashcards' ) }
			</span>
			<div
				ref={ preview }
				className="pressprimer-flashcards-math-preview"
				aria-live="polite"
			/>
			{ failed && (
				<p className="pressprimer-flashcards-problem" role="alert">
					{ __(
						'The preview could not load. You can still insert the math.',
						'pressprimer-flashcards'
					) }
				</p>
			) }
		</Modal>
	);
}
