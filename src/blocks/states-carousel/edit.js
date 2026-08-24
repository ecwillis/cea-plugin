import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, PanelRow, ExternalLink } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

/**
 * Which states appear, and their flag images, are both global (managed on
 * CEA > State Links, not per block placement — same reasoning as the US
 * States Map block), so this editor has no controls of its own beyond a
 * link to that screen. The canvas preview is the real PHP render (via
 * ServerSideRender), reading the real live directory.
 */
export default function Edit() {
	const blockProps = useBlockProps();

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'State links', 'cea-plugin' ) }>
					<PanelRow>
						<ExternalLink href="admin.php?page=cea-state-links">
							{ __(
								'Manage state links and flag images',
								'cea-plugin'
							) }
						</ExternalLink>
					</PanelRow>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<ServerSideRender block="cea/states-carousel" />
			</div>
		</>
	);
}
