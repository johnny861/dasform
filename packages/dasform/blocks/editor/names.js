const MAX_LENGTH = 60;

/**
 * Turns a label into a field name. Mirrors FormRepository::unique_name().
 *
 * @param {string} label Label.
 * @param {string} type  Field type ID.
 * @return {string} Name.
 */
export function toName( label, type ) {
	const slug = label
		.replace( /<[^>]*>/g, '' )
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9_]+/g, '_' )
		.replace( /^_+|_+$/g, '' );
	const name = /^[a-z]/.test( slug )
		? slug
		: `${ type }_${ slug }`.replace( /_+$/, '' );
	return name.slice( 0, MAX_LENGTH );
}

/**
 * Adds a number when a name is taken.
 *
 * @param {string}   name  Name.
 * @param {string[]} taken Names in use.
 * @return {string} Unique name.
 */
export function toUnique( name, taken ) {
	let unique = name;
	for ( let suffix = 2; taken.includes( unique ); suffix++ ) {
		unique = `${ name }_${ suffix }`;
	}
	return unique;
}
