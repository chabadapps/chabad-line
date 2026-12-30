# Chabad Line

The calls, texts and voicemail of your Chabad institution's phone number in one app, on the phone and the computer. It runs on your own server. **It does not need WordPress.**

![A conversation with a call recording and call notes](docs/messages.jpg)

See it with made-up people: https://www.chabadbuffalo.com/apps/line/

## What it does

- **Texts** with pictures, search, pinned people, texts for later and "after Shabbat", and automatic answers to common questions.
- **Calls** from your Chabad number, over the internet or by regular phone. Recording, pause, phone hours and blocking.
- **A phone menu** you set up yourself, with candle lighting times.
- **Voicemail as text** and **call notes** with a to-do list, both made on your own server.
- **A class line**: people call and press # for a live or a recorded class.
- **Group texts**, **call lists** and a **minyan call**.
- **Helpers** with their own sign-in.
- One **summary after Shabbat** and a **weekly email with stats**.
- On Shabbat and Yom Tov nothing rings and no text goes out.

![The weekly email](docs/email.jpg)

## Works with what you have

| | |
| --- | --- |
| **Sign-in** | Its own, or the same username and password as your WordPress or Chabad Mail on that server |
| **CiviCRM** | Optional, on any website. Brings names, call lists, birthdays and yahrzeits, and calls and texts are saved to it |
| **Chabad Mail** | Not needed. If you are signed in to it on the same domain, Chabad Line opens too |

## What you need

- A server with PHP 8.0 or newer, MySQL or MariaDB, and an address of its own, like `line.yoursite.org`
- A [Twilio](https://www.twilio.com/) account and number: about $1.15 a month, 1 to 2¢ a minute and about 1½¢ a text
- For voicemail as text: Python and 2.5 GB. For call notes: 5 GB more and 8 GB of memory. Both are optional

## Install

Download `chabad-line.zip` from [Releases](../../releases/latest) and follow [SETUP.md](SETUP.md).

Version 1.0 is new. At Chabad of Buffalo the same app runs as part of our website; this version that stands on its own was tested with made-up calls and texts, so try it with a new number before you move your main one. Setup has a button to go back.

Questions: apps@chabadbuffalo.com

## License

GPL v2 or later. `line/twilio-voice-2.19.2.min.js` is Twilio's and `sa/PHPMailer` is PHPMailer's (LGPL 2.1), each under its own license.
