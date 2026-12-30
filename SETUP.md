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

## Tips for Claude (or another AI)

Learned while building this app. Read the steps above first.

**How to work**

- **Ask first:** which number people call today and who owns it, who should answer, what the menu should say, and whether they use CiviCRM or Stripe. Only set up what they use.
- **Go one step at a time, in plain words.** This is a phone people depend on, so say before each step whether calls are affected.
- **Write down how the number is set up in Twilio before you connect it**, with a screenshot, so you can put it back by hand if needed.
- **Keep a CHANGES.md outside the app's folder** with every file you changed and why: an update replaces them.
- **Let the person type the Auth Token and the Stripe key into Setup themself.** Don't ask for them in the chat, and don't put them in notes or files.

**Testing without bothering anyone**

- **Start with a spare number, not the main one.** Forward or move the main number only after a few days of normal calls.
- **Use "Try it" in the Menu tab first.** It plays the menu without a call, and you can choose a regular day, Shabbat, Yom Tov or closed hours, so you don't have to wait for Friday.
- **Then make one real call from a phone that is not in the ring list.** Calling from the phone that should ring tells you nothing.
- **Test texts only with your own phones.** A text can't be taken back, and each one costs money.
- **A Twilio trial account only reaches numbers you verified there.** If nobody else can be called or texted, look at that before looking for a fault.

**Things that get in the way**

- **Start the texting registration early.** Approval can take days or weeks, and until then calls and voicemail work but texts in the US may not arrive.
- **Keep "Press 1 to take the call" on when a cell phone rings.** Otherwise the cell phone's own voicemail can pick up, and the caller's message ends up there.
- **Behind a proxy, the website's own address has to reach PHP unchanged.** Twilio signs the full address, so a changed host name makes real calls look false. The server's error log then says "without the right Twilio signature".
- **Check the background job after a day** with `php cron.php status`. If it stopped, calls still work, so nobody notices that voicemail text and later texts don't.

**Shabbat and Yom Tov**

- **Enter the ZIP code and compare the times shown with a calendar you trust.** Candle lighting comes from Chabad.org by US ZIP code. Without one, quiet begins at 2 PM.
- **Outside the US, or in Israel, check this first.** There is no ZIP code there, and the Yom Tov days follow the calendar outside Israel.
- **Keep the quiet check in anything you add** (`cb_ivr_quiet()`), so nothing rings, texts or charges a card on those days.

**Changing the app**

- **Change the menu in the Menu tab, not in the code.** It keeps earlier versions you can go back to, and an update doesn't touch it.
