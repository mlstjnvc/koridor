# Trio Fantasticus — How to Play

Trio Fantasticus is a race across a 9×9 board. Each player tries to get their pawn to the far side, and each player can build walls to slow the others down. The mechanics follow the classic abstract wall-and-pawn race (known commercially as _Quoridor_). The 3-player variant and the turn timer are specific to this game.

> **Status: draft, waiting for review.** Sections marked **[decision]** cover cases that the published rules leave open or that differ between sources. Each one states the ruling we're implementing.

---

## 1. Board and coordinates

- The board has 81 squares: columns **a–i** from left to right and rows **1–9** from bottom to top.
- Between the squares are **grooves**. Walls go in the grooves, never on squares.
- Walls are placed at one of the **8 × 8 = 64 groove intersections** and are either horizontal or vertical. That makes 128 possible placements in total.

```
 9  . . . . ● . . . .      ● = North pawn start (e9)
 8  . . . . . . . . .
 7  . . . . . . . . .
 6  . . . . . . . . .
 5  ● . . . . . . . ●      West start (a5), East start (i5)
 4  . . . . . . . . .
 3  . . . . . . . . .
 2  . . . . . . . . .
 1  . . . . ● . . . .      South start (e1)
    a b c d e f g h i
```

## 2. Players, seats and goals

| Seat  | Start | Goal (any square of…) | 2 players | 3 players | 4 players |
| ----- | ----- | --------------------- | :-------: | :-------: | :-------: |
| South | e1    | row 9                 |     ✔     |     ✔     |     ✔     |
| West  | a5    | column i              |           |     ✔     |     ✔     |
| North | e9    | row 1                 |     ✔     |     ✔     |     ✔     |
| East  | i5    | column a              |           |           |     ✔     |

| Players | Walls per player |
| ------- | ---------------- |
| 2       | 10               |
| 3       | 6                |
| 4       | 5                |

- **[decision] Turn order is clockwise:** South → West → North → East, skipping any empty seat. South always moves first. _(The sources don't state a direction. Clockwise matches the standard seat numbering.)_
- **[decision] 3 players use South, West and North.** East stays empty. _(None of the sources gives a 3-player setup. The seats and wall count are our own variant.)_

## 3. Your turn

On your turn you must do **exactly one** of these:

1. **Move your pawn** (see §4), **or**
2. **Place one wall** (see §5), as long as you have walls left.

You can't pass. Once you've used all your walls, you can only move your pawn.

## 4. Moving the pawn

### 4.1 Normal step

Move one square up, down, left or right (never diagonally). You can't move through a wall or onto a square another pawn is on.

### 4.2 Straight jump

If another pawn is **directly next to you** (with no wall between you), you can jump **straight over it** to the square behind it, as long as that square is on the board, free, and not cut off by a wall.

```
 before         after
 . . .          . A .      A jumps over B
 . B .          . B .
 . A .          . . .
```

### 4.3 Diagonal sidestep

If you can't make the straight jump because the square behind the other pawn is:

- cut off by a **wall**, or
- **off the board** **[decision: allowed. Wikipedia permits it, the other sources don't mention it]**, or
- taken by **another pawn** (you can never jump two pawns),

then you can move **diagonally** to the square directly **left or right of the pawn you're jumping** (as seen from your direction of travel). Each of those two squares is a separate option. An option isn't available if:

- a wall stands between the jumped pawn and that square, or
- that square is off the board, or
- **[decision]** another pawn is on that square.

```
 ═════          ═════
 . B .          A B .      wall behind B → A may go to either side of B
 . A .          . . .
```

- **You can't make a diagonal sidestep when the straight jump is possible.**
- **You can never jump over two pawns in one move.**
- Walls can't be jumped in any direction.

### 4.4 No legal move

**[decision]** It's possible (very rarely, with 3–4 players) to end up with no legal action at all: no legal pawn move, and either no walls left or nowhere legal to put one. In that case your turn passes automatically and the move log records it as a pass. This is the only time a turn is passed without a move, and it isn't a choice. All players can never be stuck at once, because every pawn always keeps a wall-free route to its goal.

## 5. Placing walls

A wall is two squares long and goes in a groove. It blocks movement between the squares on either side of it. A placement is **illegal** if:

1. any part of it sticks out past the edge of the board,
2. it **overlaps** an existing wall, even partly, along the same groove,
3. it **crosses** an existing wall of the other orientation at the same intersection **[decision: standard tournament ruling. The sources we checked don't address it]**, or
4. it leaves **any** pawn (yours included) with **no path at all** to its goal. Walls can make paths longer, but they can never close one off completely.

Walls can touch end to end and form longer barriers. Once placed, a wall can't be moved or removed.

```
 . | .        a vertical wall blocks left↔right movement for two rows
 . | .
 ─────        a horizontal wall blocks up↔down movement for two columns
```

## 6. Winning

The **first pawn to reach any square of its goal side wins**, and the match ends right away for everyone. With 3–4 players nobody plays on for 2nd place.

## 7. Turn timer (online matches only)

- Each turn has a time limit. The default is **30 seconds** and it can be changed per game.
- The countdown is shown to every player. The server keeps the official time.
- **When time runs out, the turn isn't skipped.** The match pauses and **every other player** is asked whether the player who ran out of time may continue:
    - **Everyone approves**, or the **30-second vote window** runs out (anyone who hasn't voted counts as approving): the player finishes this turn with **no time limit**. Their next turn has the normal timer again.
    - **Anyone declines**: the turn passes to the next player.
- **Pass-and-play has no timer.**

## 8. Modes

- **Online:** each seat is a different logged-in user. Everyone sees the same board and every move as it happens.
- **Pass-and-play:** one device and one logged-in user controlling every seat. 2, 3 or 4 players, no timer.

## 9. Ending a match early

- **The player who created a match can end it** at any time, while waiting for players or during play. It ends for everyone with no winner.
- **A match with no activity for 1 hour ends automatically** (configurable with `GAME_INACTIVITY_MINUTES`). Activity means a move, a player joining or the match starting. This also covers waiting rooms nobody joins and untimed extended turns.
- Either way, the game is immediately free for a new match.

---

### Sources consulted

- playquor.org rules page (2-player rules, jumps, wall blocking)
- Wikipedia, _Quoridor_ (4-player setup, board-edge sidestep, no double jumps, third-pawn sidestep)
- UltraBoardGames, _Quoridor game rules_ (wall counts, 4-player rules, running out of walls)
