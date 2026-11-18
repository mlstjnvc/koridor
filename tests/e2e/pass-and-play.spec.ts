import { expect, test } from '@playwright/test';
import {
    board,
    endMatch,
    headline,
    login,
    pawns,
    prepare,
    tapSquare,
    tapWall,
} from './support';

test('a full 3-player pass & play game on a phone', async ({ browser }) => {
    const [account] = prepare();
    const page = await login(browser, account);

    await page.getByRole('link', { name: /Luzeri pobedjuju/ }).click();
    await page
        .getByRole('button', { name: 'Pass and play, 3 players' })
        .click();
    await expect(page).toHaveURL(/\/matches\/\d+/);
    await expect(headline(page)).toHaveText('South to move');
    await expect(page.getByText('Pass the device to South')).toBeVisible();
    await expect(page.locator('[role=timer]')).toHaveCount(0); // pass & play is untimed

    // Fits a 375 px screen without sideways scrolling.
    expect(
        await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBeLessThanOrEqual(375);
    expect((await board(page).boundingBox())!.width).toBeGreaterThan(330);

    // Legal targets are highlighted: e1 → d1, e2, f1.
    await expect(page.getByRole('button', { name: /^Move to / })).toHaveCount(
        3,
    );

    // South places a wall: tap → preview (vertical) → rotate → place.
    await page.getByRole('radio', { name: /Wall/ }).click();
    await tapWall(page, 'b8v');
    await page.getByRole('button', { name: 'Rotate' }).click();
    await page.getByRole('button', { name: 'Place' }).click();
    await expect(headline(page)).toHaveText('West to move');
    await expect(
        page.getByRole('listitem').filter({ hasText: 'South' }),
    ).toContainText('5');

    await tapSquare(page, 'b5'); // West
    await expect(headline(page)).toHaveText('North to move');
    await tapSquare(page, 'd9'); // North
    await expect(headline(page)).toHaveText('South to move');

    // An overlapping wall is refused before it is ever sent.
    await page.getByRole('radio', { name: /Wall/ }).click();
    await tapWall(page, 'a8h');
    await expect(page.getByText('A wall can’t go there')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Place' })).toBeDisabled();
    await page.getByRole('button', { name: 'Cancel' }).click();
    await page.getByRole('radio', { name: 'Move' }).click();

    // Tapping a square that is not highlighted does nothing.
    await tapSquare(page, 'e3');
    await expect(headline(page)).toHaveText('South to move');

    // South runs up the e-file while West and North shuffle.
    const west = ['a5', 'b5'];
    const north = ['c9', 'd9'];
    for (const [i, square] of [
        'e2',
        'e3',
        'e4',
        'e5',
        'e6',
        'e7',
        'e8',
    ].entries()) {
        await tapSquare(page, square);
        await expect(headline(page)).toHaveText('West to move');
        await tapSquare(page, west[i % 2]);
        await expect(headline(page)).toHaveText('North to move');
        await tapSquare(page, north[i % 2]);
        await expect(headline(page)).toHaveText('South to move');
    }
    expect((await pawns(page)).South).toBe('e8');

    await tapSquare(page, 'e9');
    await expect(headline(page)).toHaveText('South wins!');
    await page.getByRole('link', { name: 'Back to Luzeri pobedjuju' }).click();
    await expect(
        page.getByRole('button', { name: 'Pass and play, 2 players' }),
    ).toBeVisible();
});

test('the creator can end a pass & play match', async ({ browser }) => {
    const [account] = prepare();
    const page = await login(browser, account);

    await page.goto('/games/luzeri-pobedjuju');
    await page
        .getByRole('button', { name: 'Pass and play, 2 players' })
        .click();
    await expect(page).toHaveURL(/\/matches\/\d+/);

    // Cancelling the modal keeps the match going.
    await page.getByRole('button', { name: 'End this match' }).click();
    const modal = page.getByRole('dialog', { name: 'End this match?' });
    await expect(modal).toContainText('no winner');
    await modal.getByRole('button', { name: 'Keep playing' }).click();
    await expect(modal).toBeHidden();
    await expect(page).toHaveURL(/\/matches\/\d+/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'South to move',
    );

    // Confirming it ends the match and frees the game.
    await endMatch(page);
    await expect(
        page.getByRole('button', { name: 'Online, 2 players' }),
    ).toBeVisible();
});

test('walls can be placed with the keyboard alone', async ({ browser }) => {
    const [account] = prepare();
    const page = await login(browser, account);
    await page.goto('/games/luzeri-pobedjuju');
    await page
        .getByRole('button', { name: 'Pass and play, 2 players' })
        .click();
    await expect(page).toHaveURL(/\/matches\/\d+/);

    await page.getByRole('radio', { name: /Wall/ }).press('Enter');
    const boardEl = page.getByRole('group', { name: /Place a wall/ });
    await boardEl.focus();

    // Arrow keys start from the centre (e5h), R rotates, Enter places.
    await page.keyboard.press('ArrowUp'); // e6h
    await page.keyboard.press('ArrowLeft'); // d6h
    await expect(boardEl).toHaveAttribute('aria-label', /Wall at d6h\./);
    await page.keyboard.press('r'); // d6v
    await expect(boardEl).toHaveAttribute('aria-label', /Wall at d6v\./);
    await page.keyboard.press('Enter');

    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'North to move',
    );
    await expect(
        page.getByRole('listitem').filter({ hasText: 'South' }),
    ).toContainText('9');

    await endMatch(page);
});
