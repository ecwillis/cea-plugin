import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	PanelColorSettings,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, PanelRow, ExternalLink } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

const DEFAULT_HIGHLIGHT_COLOR = '#2563eb';
const DEFAULT_BASE_COLOR = '#d1d5db';

/**
 * Which states are linked is global (managed on CEA > State Links, not per
 * block placement — see docs/STATES-MAP-PLAN.md), so this editor has no
 * picker at all: just color controls and a link to that screen. The canvas
 * preview is the real PHP render (via ServerSideRender), reading the real
 * live directory.
 *
 * @param {Object}   props               Block edit props.
 * @param {Object}   props.attributes    Block attributes ({ highlightColor, baseColor }).
 * @param {Function} props.setAttributes Updates block attributes.
 */
export default function Edit( { attributes, setAttributes } ) {
	const { highlightColor, baseColor } = attributes;
	const blockProps = useBlockProps();

	return (
		<>
			<InspectorControls>
				<PanelColorSettings
					title={ __( 'Colors', 'cea-plugin' ) }
					colorSettings={ [
						{
							value: highlightColor,
							onChange: ( value ) =>
								setAttributes( {
									highlightColor:
										value || DEFAULT_HIGHLIGHT_COLOR,
								} ),
							label: __( 'Highlight color', 'cea-plugin' ),
						},
						{
							value: baseColor,
							onChange: ( value ) =>
								setAttributes( {
									baseColor: value || DEFAULT_BASE_COLOR,
								} ),
							label: __( 'Base color', 'cea-plugin' ),
						},
					] }
				/>
				<PanelBody title={ __( 'State links', 'cea-plugin' ) }>
					<PanelRow>
						<ExternalLink href="admin.php?page=cea-state-links">
							{ __( 'Manage state links', 'cea-plugin' ) }
						</ExternalLink>
					</PanelRow>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<ServerSideRender
					block="cea/states-map"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
