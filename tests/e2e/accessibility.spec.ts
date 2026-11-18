import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';
import { endMatch, login, prepare, tapWall } from './support';

/** WCAG 2.x A/AA violations rated serious or critical by axe. */
async function seriousViolations(page: Page) {
    // Let CSS transitions (e.g. a button fading from disabled to enabled) finish first,
    // otherwise axe measures half-faded colours.
    await page.waitForTimeout(400);
    const { violations } = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();

    return violations
        .filter((v) => v.impact === 'serious' || v.impact === 'critical')
        .map(
            (v) =>
                `${v.id}: ${v.help} (${v.nodes.map((n) => n.target.join(' ')).join(', ')})`,
        );
}

for (const scheme of ['light', 'dark'] as const) {
    test(`no serious accessibility violations (${scheme})`, async ({
        browser,
    }) => {
        const [account] = prepare();

        const guest = await (
            await browser.newContext({ colorScheme: scheme })
        ).newPage();
        await guest.goto('/login');
        expect(await seriousViolations(guest), 'login').toEqual([]);

        const page = await login(browser, account);
        await page.emulateMedia({ colorScheme: scheme });
        expect(await seriousViolations(page), 'lobby').toEqual([]);

        await page.goto('/games/luzeri-pobedjuju');
        expect(await seriousViolations(page), 'game page').toEqual([]);

        await page
            .getByRole('button', { name: 'Pass and play, 4 players' })
            .click();
        await expect(page).toHaveURL(/\/matches\/\d+/);
        expect(await seriousViolations(page), 'board, move mode').toEqual([]);

        await page.getByRole('radio', { name: /Wall/ }).click();
        await tapWall(page, 'e5h');
        expect(await seriousViolations(page), 'board, wall preview').toEqual(
            [],
        );

        // The end-match confirmation modal (focus is trapped inside it while open).
        await page.getByRole('button', { name: 'End this match' }).click();
        const modal = page.getByRole('dialog', { name: 'End this match?' });
        await expect(modal).toBeVisible();
        await expect(
            modal.getByRole('button', { name: 'Keep playing' }),
        ).toBeVisible();
        expect(await seriousViolations(page), 'end-match modal').toEqual([]);
        await page.screenshot({
            path: `test-results/end-match-modal-${scheme}.png`,
        });
        await page.keyboard.press('Escape'); // closes like "Keep playing"
        await expect(modal).toBeHidden();

        await endMatch(page);
    });
}
