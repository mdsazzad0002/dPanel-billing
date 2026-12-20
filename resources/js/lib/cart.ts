import { cycleLabels } from '@/lib/format';
import type { CartLine } from '@/types/order';

export const yearsText = (years: number): string =>
    `${years} ${years === 1 ? 'year' : 'years'}`;

/** What a line of the cart is, under its name. */
export function lineText(line: CartLine): string {
    if (line.type === 'hosting') {
        return `Hosting, ${(cycleLabels[line.cycle] ?? line.cycle).toLowerCase()}`;
    }

    return `${line.action === 'transfer' ? 'Transfer' : 'Registration'}, ${yearsText(line.years)}`;
}
