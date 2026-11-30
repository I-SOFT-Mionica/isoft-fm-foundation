/**
 * An address in wp-admin, from the site's own admin URL (set by PHP as
 * window.isoftFmfAdminUrl). window.location.origin + '/wp-admin/' broke
 * sites where WordPress lives in a subfolder.
 *
 * @param {string} path Path after wp-admin/, e.g. 'post.php?post=1&action=edit'.
 * @return {string} The full address.
 */
export const adminUrl = ( path ) => {
	const base = window.isoftFmfAdminUrl || '/wp-admin/';
	return ( base.endsWith( '/' ) ? base : `${ base }/` ) + path;
};
