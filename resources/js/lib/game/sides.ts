import type { Side } from '@/types/game';

/** Display data per seat. Colours are CSS variables defined in resources/css/app.css. */
export const SIDES: Record<
    Side,
    { label: string; color: string; goal: string }
> = {
    south: { label: 'South', color: 'var(--side-south)', goal: 'top edge' },
    west: { label: 'West', color: 'var(--side-west)', goal: 'right edge' },
    north: { label: 'North', color: 'var(--side-north)', goal: 'bottom edge' },
    east: { label: 'East', color: 'var(--side-east)', goal: 'left edge' },
};
