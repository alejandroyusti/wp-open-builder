// Texts are written in English in the code. "npm run build" collects them so WordPress can translate them.
export const t = ( text: string, ...values: ( string | number )[] ): string => {
	const translated = window.wobData?.texts?.[ text ] ?? text;
	let i = 0;
	return translated.replace( /%(?:(\d)\$)?[sd]/g, ( _, position ) => String( values[ position ? position - 1 : i++ ] ?? '' ) );
};
