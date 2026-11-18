### Objective:
Create a Dockerized Laravel/PHP/MySql/Vue/TypeScript/Tailwind project which should be created in a way that seamlessly supports local development and can easily be deployed on an AWS EC2 Ubuntu instance.
Create a detailed README file describing all the necessary steps. Also create a shell script to be executed on the EC2 instance for easier move to production. It should cover everything that needs to be installed/executed/modified so the application could be served.

The application will need login and a seeder for the users (4 in total, for the beginning create random email/password combos)

### What are we making
There is a game called Quorridor, we are re-creating the exact gameplay according to the existing rules. Look for sources online and make sure to extensively cover the rules
so we can implement them properly. One implementation example would be https://playquor.org/. There should also be a separate README file for the actual gameplay. There could be 2,3 (6 blocks per player), or 4 players and all users in the game should see the same board and instantly see the moves.
There should be a timer for each player's move (30 seconds, configurable). Must be responsive with mobile devices in mind. There should be a support for pass and play (2,3 or 4 players).
