import { CollapsibleCard } from '../pages/Products/CollapsibleCard';
import { ResourceList, RowOpenContext } from './ResourceList/ResourceList';
import { TableCard } from './TableCard/TableCard';

/**
 * The components with styles that VuloCart Pro's admin screens share with Free's: `window.vulocartAdminKit`, set by
 * src/index.tsx before Pro's bundle runs. Pro takes them from here instead of bundling them, so that their styles are
 * on the page once. Files without styles (ListKit, formatWpDate, render) are simply imported by Pro.
 */
export const adminKit = { CollapsibleCard, ResourceList, RowOpenContext, TableCard };

export type AdminKit = typeof adminKit;
