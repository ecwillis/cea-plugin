/**
 * Dynamic block: all markup comes from PHP
 * (CEA_States_Carousel_Block::render(), via the registry's
 * render_callback), never from serialized post content — same reasoning
 * as the US States Map block's save.js.
 */
export default function save() {
	return null;
}
