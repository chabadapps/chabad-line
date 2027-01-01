# Setting up Chabad Line

You can do this yourself, or give this page to Claude Code on your server and say "Install Chabad Line".

> **Claude:** before you install, update or change anything, back up the files and the database, and check that the backup is there. Say in one line what you are about to do before each step that changes the live site. Report what passed and what didn't at the end.

1. **Its own address.** In your hosting panel add a subdomain, like `line.yoursite.org`, with https. Unzip `chabad-line.zip` and put what is inside the `chabad-line` folder in the folder of that address. On nginx, use `nginx.conf.example`. On a free Oracle server, [open it to visitors first](#on-a-free-oracle-server).
2. **A database.** Make an empty MySQL or MariaDB database and a user for it.
3. **Open the address.** Fill in the form. It makes `config.php` and signs you in.
4. **Setup, from top to bottom:**
   - *Your Chabad House*: the name, the phone that rings and the ZIP code for candle lighting. Without a ZIP code the phone is quiet from 2 PM on Friday until midnight after Shabbat.
   - *Twilio*: the Account SID, the Auth Token and your number. The token is kept encrypted, only to check Twilio’s signature. If you change it in Twilio, connect here again.
   - *Point your number here*: from then on calls and texts come to Chabad Line. You can go back with one button.
   - *Phone menu*: what each key does, to begin with. After that, change everything in the **Call Flow** tab of the app.
   - *Email*: where voicemails and the weekly email come from.
5. **Background jobs.** Have the server run the line that Setup shows every minute. Voicemail as text, moving recordings off Twilio and group texts depend on it.
6. **Install the app** on your phone: open the address, sign in, and choose Install in Settings.

## The same sign-in as WordPress or Chabad Mail

In Setup, *The same sign-in as your other apps*, give the folder of that WordPress or Chabad Mail on this server. Its settings file is read to find the database, and nothing is changed there. From WordPress only administrators can come in, and someone who stops being one, or changes the password, is signed out within 5 minutes. A second code (two-step sign-in) of that website is not asked for here.

## CiviCRM

It can be on another website. Turn on the AuthX extension there, let it accept an API key, and give your own contact an API key. Put the address and the key in Setup.

## Salesforce (ChabadOne)

ChabadOne is built on Salesforce. In Setup, *Your donor database*, choose Salesforce. You can use CiviCRM or Salesforce, one at a time.

Try it with one person first, and look in Salesforce that what was saved is right.

You are the administrator of your Salesforce, so you can do these steps yourself. If someone else set it up for you, send them these steps.

1. In Salesforce, press the gear, then Setup. Search for *External Client App Manager* and press *New External Client App*.
2. Name it Chabad Line and fill in your email. Under *API*, turn on *Enable OAuth*. As the callback URL give the address of your app (it is not used). Add the scope *Manage user data via APIs (api)*, turn on *Enable Client Credentials Flow*, and press Create.
3. In the app’s *Policies*, press Edit, turn on *Enable Client Credentials Flow* there too, and in *Run As* put a user who may see and edit Contacts, Opportunities, Campaigns and Tasks. The app can do what that user can do, so do not give more than that.
4. In its *Settings*, under OAuth Settings, open *Consumer Key and Secret* and copy both.
5. In Setup, search for *My Domain* and copy the address. It ends in `.my.salesforce.com`.
6. Put the three in Setup and press Connect. It says the name of your organization and how many people are there. New settings in Salesforce can take 10 minutes to work.

**Fields of your own.** After it is connected, Setup shows lists of the fields in your Salesforce. Choose the checkbox for people who asked for no texts, the next Hebrew birthday and, if you have them, yahrzeits. All are optional. Until the checkbox for no texts is chosen, the app knows only about people who texted STOP.

**What is what in Salesforce**

| In the app | In Salesforce |
| --- | --- |
| People, phones, email, address | Contacts (cell, phone, home and other phone, one email, mailing address) |
| Gifts | Opportunities that were won |
| Events and who comes | Campaigns with a start date, and their members |
| Groups | Active campaigns without a start date (the 60 changed last) |
| Family | Contacts of the same household |
| Calls, texts and notes | Completed tasks of that person |
| Tags | Not used |

Salesforce allows a number of requests a day. If it is used up, the app rests for 10 minutes and tries again. Everything else keeps working.

## Home, suggested replies and an AI assistant

- **Home** shows who needs a response and today’s outreach. The lists come from the donor database in Setup; without one, Home shows only who needs a response and your own call list.
- **Whoever gives is under Thank-yous on Home**, with the amount and the day, until you tap Done. This counts gifts in your donor database and gifts by text or phone in Chabad Line. A new gift can take 10 minutes to show. Monthly donors are there only after their first payment. To see them every month: Settings, *Donations*, *Monthly donors: every month*.
- **Taking people off that list:** swipe right or tap ✓ when it is done or needs no reply, and swipe left to snooze. Someone who writes or calls again comes back by themselves. Snoozed people come back on the list without a notification.
- **Suggested replies** are off until you add your own Claude key: Settings, *AI features*. The key is kept encrypted. When you tap *Suggest replies*, the last 20 messages of that one conversation and the person's first name go to Anthropic, which keeps them for 30 days. Nothing is sent to the person until you press send. It uses the model `claude-opus-5-6`, usually 1¢ or 2¢ each time, and another Claude model answers if that one declines. You can choose the fast model `claude-haiku-5-5` instead, for less than ¼¢.
- **More help from Claude**, each with its own switch: *Improve my words* and *Translate* (under + in a conversation) send only that text. *Sum up before a call* (on Details) sends the last 60 texts and voicemails with that person and their first name. Your notes go along only when *Also read my notes* is on. A conversation you made private is never sent.
- **Connect an AI assistant** is off too. Turn it on in Settings, *AI features*, and add the address it shows in Claude or ChatGPT as a connector. The address is not a secret: the assistant sends you to your own line, where you sign in, choose what it may see (people, conversations, and private notes, which start off) and when its access ends. Only the owner can do this, not a team member. Each assistant has its own access, which *Disconnect* ends right away, and *What was opened* lists everything it looked at in the last 90 days. It can't send, call or change anything. Your line needs https for this. An older private address no longer works: connect once more.

## When someone signs in

Every new sign-in, yours or a helper's, sends an email to the address in Setup (*Email*), with the device, the time and the internet address, and a notification to your own phone. If it was not you, change the password. A device that signs out stops getting notifications.

Settings, *Signed-in devices*, lists every phone and computer that opened the app, and can sign one out. It also stops that device's notifications.

## Follow-ups, questions by text and the website form

- **Follow-ups** are on from the start: Settings, *Community tools*. You get a notification when it is time, never on Shabbat or Yom Tov.
- **Questions by text**, **MENU** and **CALL ME** are off until you turn them on in Settings, *Messaging*. There are ready-made questions for a mezuzah, shofar, megillah, menorah, matzah, a Shabbat meal and a visit, and you can write your own. They need a registered number.
- **Website form**: Settings, *Community tools*. It gives you a link (`/ask`) and a line of code for your own website. What people write goes to Follow-ups, and no text is sent.
- **Your address** (Settings, *Messaging*) fills in `{address}` in replies and answers.

## Sending videos and voice messages

Phone companies accept only small files, so the server makes them smaller first. That needs *voicemail as text* (below); if you installed it before 1.5, run `bash programs/setup.sh` once more. A voice message can be 2 minutes and a video 40 seconds. Without it, only files that are already small (up to about half a megabyte) can go out. PHP also has to accept the file: set `upload_max_filesize` and `post_max_size` to 64M or so.

## Donations

1. In Stripe, open Developers, API keys, and make a restricted key with Checkout Sessions, Customers, PaymentIntents and PaymentMethods, all with write. Put it in Setup, under *Stripe, for donations*. It is kept encrypted.
2. In the app, open Settings, Donations, and turn on *Donations by text*. Texts need a registered number, see below.
3. To save gifts in CiviCRM, the person of the API key also needs permission to view and edit contributions.
4. **A card by phone** is optional. In the Twilio Console, turn on PCI Mode (it can’t be turned off again for that account) and install the Stripe Pay Connector. Put the connector’s name in Settings, Donations, By phone. Twilio charges 15¢ for each card payment. Then choose *Take a donation* for a number in the Call Flow tab.

A saved card is charged only when that person answers your text with an amount, and never by a phone call. More than $1,000 needs an OK first. Nothing is charged on Shabbat or Yom Tov. Try it first with a test key of Stripe (`rk_test_…`): no real card is charged.

## Voicemail as text, call notes and the menu’s voice

    bash programs/setup.sh            # voicemail as text
    bash programs/setup.sh live       # also the words while the caller is still speaking
    bash programs/setup.sh notes      # call notes too
    bash programs/setup.sh voice      # a natural voice for the phone menu

Without the voice, Twilio’s voice says what you type in the Call Flow tab. With voicemail as text installed, one recording of a whole greeting can also be cut into its parts for you.

It needs Python 3.10 or newer with `venv` (on Ubuntu and Debian: `sudo apt install python3-venv`). Run it as the user the website runs as. If you set `CBL_DATA` in `config.php`, add that folder at the end.

### The words while they are still speaking

`bash programs/setup.sh live` adds a small program that runs all the time. Twilio sends it the sound of a voicemail while it is being left, and the words show on the call page a few seconds later. The sound is not saved and goes to no other company. After `setup.sh`, two steps need root, and the script prints them with the right folders filled in:

1. Copy `chabad-line-live.service` to `/etc/systemd/system/` and start it. It uses at most 2 processor cores and 1.5 GB of memory, and lets go of the memory when no one is calling.
2. Put the `/cb-live/ws/` block of `nginx.conf.example` in the nginx settings of this address. On Apache, turn on `proxy_wstunnel` and add `ProxyPass "/cb-live/ws/" "ws://127.0.0.1:18790/cb-live/ws/"`. Cloudflare passes it on without changes.

Then look at Settings, *System status*: *Voicemail while they speak* should say that the program answers. Turn it on or off in Settings, *Notifications and reminders*. If the program stops, callers notice nothing: the voicemail is recorded as always and its text comes afterwards. Twilio charges for this (Media Streams, by the minute; see the current price at twilio.com/en-us/voice/pricing). In a place where everyone has to agree to a recording, say in your voicemail greeting that messages are recorded and written out.

> **Claude:** after installing, leave a test voicemail from another phone with the call page open. This part was tested with made-up calls, so check it with a real one. If no words come, look at `journalctl -u chabad-line-live` and at whether nginx answers 403 for `/cb-live/ws/x` (that is right) or 404 (the block is missing).

## A spare greeting, for when your website is down

Twilio asks your website what to do with every call. When the website does not answer, callers hear an error. A spare greeting is kept at Twilio itself, so it works then too: the caller hears a few words and can leave a message. It rings no phone, so it is also right on Shabbat and Yom Tov.

1. In the [Twilio Console](https://www.twilio.com/console/runtime/twiml-bins), open *TwiML Bins* (under *Developer tools*) and make a new one. Name it `Spare goodbye`, put this in, and press *Create*:

   ```xml
   <?xml version="1.0" encoding="UTF-8"?>
   <Response>
     <Say voice="Polly.Joanna-Neural">Thank you. Goodbye.</Say>
     <Hangup/>
   </Response>
   ```

2. Open it again and copy its URL.
3. Make a second one, named `Spare greeting`. Put in your own name, and the URL you copied in place of `PASTE-THE-URL-HERE`:

   ```xml
   <?xml version="1.0" encoding="UTF-8"?>
   <Response>
     <Say voice="Polly.Joanna-Neural">Thank you for calling Chabad House. We cannot come to the phone right now. Please leave your name, your number and a message after the tone, and we will call you back. If anyone is in danger, please hang up and call 9 1 1.</Say>
     <Record action="PASTE-THE-URL-HERE" maxLength="240" timeout="6" finishOnKey="#" playBeep="true"/>
   </Response>
   ```

   Without the first one, the greeting would begin again after every message.
4. Copy the URL of `Spare greeting`. Open your phone number in Twilio, and under *Voice* find what to do when the *primary handler fails*. Choose *Webhook*, paste the URL, and save. Do not change *A call comes in*: that stays your own website.
5. In the app, open Settings, *System status*. *Spare greeting* now says *Working*.

**Good to know**

- Messages left there are only in Twilio, with the call recordings. They do not come to Voicemail in the app, and there is no notification. After your website was down, look there.
- To try it, buy a second number for a day and let its calls go straight to `Spare greeting`. Do not switch your website off for it.
- Twilio changes its Console now and then, so a button may have a slightly different name.

## Texting in the United States

Phone companies only deliver texts from a registered number. Register it in the Twilio Console (Messaging, Regulatory Compliance, A2P 10DLC).

## Good to know

- **Every call and text is checked for Twilio’s signature**, so no one can pretend to be a caller. It begins with the first real call or text. Coming from 1.4.2 or older? In Setup, connect your number once more, so that the token is there.
- `php cron.php status` shows when the jobs last ran. `php cron.php password you@example.org` sets a new password.
- Behind Cloudflare, add `define( 'CBL_CLOUDFLARE', true );` to `config.php`, so that wrong passwords are counted for each visitor.
- Recording a call: in some states everyone on the call has to agree.
- Made `config.php` by hand? Open the address: it asks for the key in that file and then who signs in first.
- **New in 4.0:** follow-ups, questions by text, answers to group texts that are counted, private conversations, System status, more help from Claude, and a sign-in for AI assistants. The menu at the top is short: the tools are under *Community tools*, and reports and the team under *Management*.
- **New in 3.0:** the bottom bar is Home, Phone, Messages, Contacts and Call Flow. Calls and voicemail are together under Phone, the keypad opens from the round button there, and the Menu tab is now called Call Flow.
- To update: back up the files and the database first, and check that the backup is there. Then replace everything except `config.php` and `data/`. Your settings, messages and menu stay. Coming from 1.1, your phone menu from Setup moves into the Call Flow tab. If you gave Setup a recording of your own, it keeps playing until you switch on the menu at the bottom of the Call Flow tab. To cut recordings into parts, run `bash programs/setup.sh` once more.

## Easy addresses, and Cloudflare

Recommended addresses, because they are easy to remember: `mail.yoursite.org` for Chabad Mail, `stats.yoursite.org` for Chabad Stats and `line.yoursite.org` for Chabad Line. If one is already used, for example `mail.` for your webmail, leave it alone and pick another, like `email.`.

If your domain is at Cloudflare (the free account is enough), Claude can do that part for you:

1. **Make a token with full access** (recommended, so Claude doesn't get stuck halfway). On dash.cloudflare.com: **My Profile → API Tokens → Create Token → Create Custom Token**. Under *Permissions* add the **Account** and **Zone** permissions Claude needs, each with **Edit**. At least these Zone ones: DNS, Zone, Zone Settings, SSL and Certificates, Cache Rules, Cache Purge, Zone WAF. Under *Account Resources* choose your account, and under *Zone Resources* choose **All zones**. Leave out *Billing*, which none of this needs. Use a token and not the *Global API Key*: a token can be deleted by itself at any time. If you want to give less, choose **Specific zone → your domain**; that is enough for these apps.
2. **Keep it on the server**, in a file only you can read. It is shown once. Put it there yourself instead of pasting it into a chat:
   ```bash
   mkdir -p ~/.cloudflare && chmod 700 ~/.cloudflare
   read -rsp "Token: " T && printf %s "$T" > ~/.cloudflare/token && chmod 600 ~/.cloudflare/token; unset T
   ```
   Then tell Claude the token is in `~/.cloudflare/token`.
3. **Ask for a wildcard.** One DNS record, type A, name `*`, pointing at the server's IP address, with the proxy (orange cloud) on. Every address you didn't set up separately then reaches your server, so a new app needs no DNS change. Addresses that already have their own record stay as they are.
4. **The server still has to know each address:** add the subdomain there, with its own folder and HTTPS. A free Cloudflare *Origin Certificate* for `yoursite.org` and `*.yoursite.org` covers all of them, as long as the proxy stays on.

Whoever has this token controls your domain, so never put it in a file that visitors can open, in GitHub or in an email. To take the access back, delete the token on the same Cloudflare page.

## On a free Oracle server

A new Oracle Cloud server needs two things that other hosting usually has already. It also has no hosting panel, and you don't need one: Claude can set up the web server, PHP, the database and HTTPS directly.

**1. Open it to visitors.** A new server is closed to the internet, except for signing in to it (SSH). So the app can be installed correctly and its address still doesn't open. There are two locks, and both have to be opened for ports 80 and 443:

- **At Oracle:** Networking → Virtual cloud networks → your network → your subnet → its **security list** → **Add ingress rules**. Source `0.0.0.0/0`, protocol TCP, destination ports `80,443`.
- **On the server itself.** Ubuntu from Oracle blocks these ports too:
  ```bash
  sudo iptables -I INPUT 1 -p tcp -m multiport --dports 80,443 -j ACCEPT
  sudo netfilter-persistent save
  ```
  On Oracle Linux:
  ```bash
  sudo firewall-cmd --permanent --add-service=http --add-service=https
  sudo firewall-cmd --reload
  ```

Don't remove the rule for port 22, or you lock yourself out, and never open the database port (3306). Then point `line.yoursite.org` at the server's public IP address with an A record where your DNS is, turn on HTTPS, and open the address from a phone that is not on your Wi-Fi.

If the DNS is at Cloudflare, set **SSL/TLS** there to **Full (strict)** once the server has its own certificate. "Flexible" can make the page reload forever.

**2. Email can't go out the usual way.** Oracle blocks port 25, which servers use to send email by themselves ([Oracle's notice](https://docs.oracle.com/en-us/iaas/releasenotes/changes/f7e95770-9844-43db-916c-6ccbaf2cfe24/index.htm)). This matters for voicemails by email, the weekly email and password resets. Calls and texts are not affected. Use a mail service instead: SMTP2GO (`mail.smtp2go.com`, port 2525) or Amazon SES (port 587). Fill it in under **Setup → Email**.

## Tips for Claude (or another AI)

Learned while building this app. Read the steps above first.

**How to work**

- **Ask first:** which number people call today and who owns it, who should answer, what the menu should say, and whether they use CiviCRM, Salesforce or Stripe. Only set up what they use.
- **Go one step at a time, in plain words.** This is a phone people depend on, so say before each step whether calls are affected.
- **Write down how the number is set up in Twilio before you connect it**, with a screenshot, so you can put it back by hand if needed.
- **Keep a CHANGES.md outside the app's folder** with every file you changed and why: an update replaces them.
- **Let the person type the Auth Token and the Stripe key into Setup themself.** Don't ask for them in the chat, and don't put them in notes or files.

**Testing without bothering anyone**

- **Start with a spare number, not the main one.** Forward or move the main number only after a few days of normal calls.
- **Use *Preview phone menu* in the Call Flow tab first.** It plays the menu without a call, and you can choose a regular day, Shabbat, Yom Tov or closed hours, so you don't have to wait for Friday.
- **Then make one real call from a phone that is not in the ring list.** Calling from the phone that should ring tells you nothing.
- **After connecting a donor database, change one person's details and look there.** The app writes to the real records, so check the first one before using it every day.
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

- **Change the menu in the Call Flow tab, not in the code.** It keeps earlier versions you can go back to, and an update doesn't touch it.
