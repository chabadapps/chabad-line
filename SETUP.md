# Setting up Chabad Line

You can do this yourself, or give this page to Claude Code on your server and say "Install Chabad Line".

1. **Its own address.** In your hosting panel add a subdomain, like `line.yoursite.org`, with https. Unzip `chabad-line.zip` and put what is inside the `chabad-line` folder in the folder of that address. On nginx, use `nginx.conf.example`.
2. **A database.** Make an empty MySQL or MariaDB database and a user for it.
3. **Open the address.** Fill in the form. It makes `config.php` and signs you in.
4. **Setup, from top to bottom:**
   - *Your Chabad House*: the name, the phone that rings and the ZIP code for candle lighting. Without a ZIP code the phone is quiet from 2 PM on Friday until midnight after Shabbat.
   - *Twilio*: the Account SID, the Auth Token and your number. The token is kept encrypted, only to check Twilio’s signature. If you change it in Twilio, connect here again.
   - *Point your number here*: from then on calls and texts come to Chabad Line. You can go back with one button.
   - *Phone menu*: what each key does, to begin with. After that, change everything in the **Menu** tab of the app.
   - *Email*: where voicemails and the weekly email come from.
5. **Background jobs.** Have the server run the line that Setup shows every minute. Voicemail as text, moving recordings off Twilio and group texts depend on it.
6. **Install the app** on your phone: open the address, sign in, and choose Install in Settings.

## The same sign-in as WordPress or Chabad Mail

In Setup, *The same sign-in as your other apps*, give the folder of that WordPress or Chabad Mail on this server. Its settings file is read to find the database, and nothing is changed there. From WordPress only administrators can come in, and someone who stops being one, or changes the password, is signed out within 5 minutes. A second code (two-step sign-in) of that website is not asked for here.

## CiviCRM

It can be on another website. Turn on the AuthX extension there, let it accept an API key, and give your own contact an API key. Put the address and the key in Setup.

## Donations

1. In Stripe, open Developers, API keys, and make a restricted key with Checkout Sessions, Customers, PaymentIntents and PaymentMethods, all with write. Put it in Setup, under *Stripe, for donations*. It is kept encrypted.
2. In the app, open Settings, Donations, and turn on *Donations by text*. Texts need a registered number, see below.
3. To save gifts in CiviCRM, the person of the API key also needs permission to view and edit contributions.
4. **A card by phone** is optional. In the Twilio Console, turn on PCI Mode (it can’t be turned off again for that account) and install the Stripe Pay Connector. Put the connector’s name in Settings, Donations, By phone. Twilio charges 15¢ for each card payment. Then choose *Take a donation* for a number in the Menu tab.

A saved card is charged only when that person answers your text with an amount, and never by a phone call. More than $1,000 needs an OK first. Nothing is charged on Shabbat or Yom Tov. Try it first with a test key of Stripe (`rk_test_…`): no real card is charged.

## Voicemail as text, call notes and the menu’s voice

    bash programs/setup.sh            # voicemail as text
    bash programs/setup.sh notes      # call notes too
    bash programs/setup.sh voice      # a natural voice for the phone menu

Without the voice, Twilio’s voice says what you type in the Menu tab. With voicemail as text installed, one recording of a whole greeting can also be cut into its parts for you.

It needs Python 3.10 or newer with `venv` (on Ubuntu and Debian: `sudo apt install python3-venv`). Run it as the user the website runs as. If you set `CBL_DATA` in `config.php`, add that folder at the end.

## Texting in the United States

Phone companies only deliver texts from a registered number. Register it in the Twilio Console (Messaging, Regulatory Compliance, A2P 10DLC).

## Good to know

- **Every call and text is checked for Twilio’s signature**, so no one can pretend to be a caller. It begins with the first real call or text. Coming from 1.4.2 or older? In Setup, connect your number once more, so that the token is there.
- `php cron.php status` shows when the jobs last ran. `php cron.php password you@example.org` sets a new password.
- Behind Cloudflare, add `define( 'CBL_CLOUDFLARE', true );` to `config.php`, so that wrong passwords are counted for each visitor.
- Recording a call: in some states everyone on the call has to agree.
- Made `config.php` by hand? Open the address: it asks for the key in that file and then who signs in first.
- To update: replace everything except `config.php` and `data/`. Your settings, messages and menu stay. Coming from 1.1, your phone menu from Setup moves into the Menu tab. If you gave Setup a recording of your own, it keeps playing until you switch on the menu at the bottom of the Menu tab. To cut recordings into parts, run `bash programs/setup.sh` once more.
