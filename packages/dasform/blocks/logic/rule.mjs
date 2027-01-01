/**
 * Compiles a validation pattern. The same rules apply in src/Fields/ValidationRule.php.
 *
 * @param {string} pattern Regular expression, without delimiters.
 * @return {RegExp|null} Expression for the whole value, or null when the pattern is broken.
 */
export function compile( pattern ) {
	try {
		// Compiled alone first, so that "a)|(b" cannot close the group below.
		RegExp( pattern, 'u' );
		return new RegExp( `^(?:${ pattern })$`, 'u' );
	} catch {
		return null;
	}
}

/**
 * Whether the whole value matches a pattern. A broken pattern accepts everything.
 *
 * @param {string} pattern Regular expression, without delimiters.
 * @param {string} value   Value.
 * @return {boolean} Whether it matches.
 */
export function matches( pattern, value ) {
	return compile( pattern )?.test( value ) ?? true;
}
