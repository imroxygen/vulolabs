import type { Option, OptionValue } from './variantsModel';

/** A value's colour dot or picture dot (shape from `--shape`); nothing for Button and Dropdown options. */
export function Swatch( { option, value, url, size = '' }: { option: Option; value: OptionValue; url: string | null; size?: '' | 'xs' | 'lg' } ) {
	if ( 'color' === option.showAs ) {
		return <span className={ `sw sw-color ${ size }` } style={ { background: value.color ?? '#ddd' } } />;
	}

	if ( 'image' === option.showAs ) {
		return url ? <span className={ `sw sw-img ${ size }` } style={ { backgroundImage: `url('${ url }')` } } /> : <span className={ `sw sw-img empty ${ size }` } />;
	}

	return null;
}
