# Chabad Line

The calls, texts and voicemail of your Chabad institution's phone number in one app, on the phone and the computer. It runs on your own server. **It does not need WordPress.**

![Home: who needs a response, and today’s outreach (made-up people)](docs/home.jpg)

![A conversation with a call recording and call notes](docs/messages.jpg)

See it with made-up people: https://www.chabadapps.com/line/

## What it does

- **Home**: who needs a response, and today’s outreach: birthdays, Jewish birthdays, yahrzeits, thank-yous, first gifts, new people and who gave last year. One person after another, with the reason. Swipe someone right when it is taken care of, or left to snooze them until later. In Messages, swipe right for read or unread.
- **A page for every person** with their details, giving, family and events. Details can be changed there.
- **A subject after every call**, like "Happy Birthday" or "Check In".
- **Texts** with pictures, videos, voice messages and reactions, search, pinned people, emoji, and automatic answers to common questions.
- **Schedule send**: touch the plane with the clock next to your message and choose a time. The text goes out at that time, also when your phone is off, and the conversation shows how long is left. You can change it, send it now or cancel it.
- **Trash**: deleted conversations can be brought back for 30 days. One-time sign-in codes are deleted by themselves after 24 hours.
- **Calls** from your Chabad number, over the internet or by regular phone. Recording, phone hours and blocking.
- **A dialer** that finds people by name or number while you type, with speed dial and key sounds.
- **Your phone’s text size**, or your own text size, zoom, light or dark, and message color, in Settings.
- **A phone menu you control from the app**, in the Call Flow tab. Turn any number on or off, change one sentence by typing or recording it, open submenus, and ring one phone or several, at once or one after another. A number can also text the caller the address or a link, or take a request for a call back. Announcements start and stop by themselves, or come back every year before a holiday, candle lighting times fill in by themselves, you can try it all without calling, for any day and time, and *Check my Call Flow* lists problems in plain words.
- **Pause calls**: every call or only one number of the menu, now, on a date or every week. The caller hears it ring as always and then your voicemail greeting, and no phone rings on your side.
- **Donations by text.** You ask, the person answers with an amount, and the card they saved is charged. Without a saved card, or when someone texts GIVE, they get a link to a secure Stripe page. Callers can also type a card on the keypad. Gifts are saved in CiviCRM.
- **Saved replies**, a list of who **still needs an answer**, and an **activity page** for you and each team member.
- **Voicemail as text** and **call notes** with a to-do list, both made on your own server.
- **See a call as it happens.** A notification comes when someone reaches your greeting. Tap it to see who it is, when you were last in touch and what they hear right now, word by word. Pick up in the app, or press *Don't ring me* and they can leave a message.
- **Voicemail while they speak** (optional): read the words while the caller is still leaving the message, and pick up if you want. A small program on your own server writes them.
- **After a call**, a page to save what it was about, a note and a follow-up under that person.
- **A missed call and its voicemail are separate lines** in the log. The missed call shows what the caller heard and pressed.
- **Signed-in devices**: every phone and computer that opened the app, with a way to sign one out. Every new sign-in sends an email.
- **A short tour** the first time the app opens.
- **A class line**: people call and press # for a live or a recorded class.
- **Help from Claude**, with your own key: suggested replies, warmer or shorter wording, translation, and a summary before a call. Everything happens only when you tap it, and nothing is sent by itself. Also a view-only connection for an AI assistant such as Claude or ChatGPT. You sign in to connect it, choose what it may see, can disconnect it any time, and see a list of everything it opened. Both are off until you turn them on.
- **One text to everyone coming to an event**, with their first names.
- **Thank-yous**: whoever gives is on Home, with the amount and the day, until you call and tap Done.
- **Follow-ups**: one list of what must not be forgotten, on Home when it is time. **Not in touch** shows people you have not called or texted for a while.
- **Group texts**, also with a question: who is coming, who can help, or a poll. The answers are counted. **Call lists**, with calls or personal texts, and a **minyan request**.
- **Questions by text**: a word like MEZUZAH starts a few questions, and the answers go to Follow-ups. People can text MENU or CALL ME, and there is a short form for your website.
- **Private conversations** that are hidden from team members, AI and your donor database.
- **System status** checks your number, texting and more every hour, and tells you when something stops working.
- **Team members** with their own sign-in.
- One **summary after Shabbat** and a **weekly email with stats**.
- **Checks Twilio’s signature** on every call and text, so no one can pretend to be a caller.
- On Shabbat and Yom Tov nothing rings and no text goes out. Callers hear that you are closed and can leave a message.

![A donation by text](docs/give.jpg)

![The Call Flow tab: what callers hear and where each number goes](docs/menu.jpg)

![The weekly email](docs/email.jpg)

## Works with what you have

| | |
| --- | --- |
| **Sign-in** | Its own, or the same username and password as your WordPress or Chabad Mail on that server |
| **CiviCRM** | Optional, on any website. Brings names, call lists, birthdays and yahrzeits, and calls and texts are saved to it |
| **Salesforce (ChabadOne)** | Optional, instead of CiviCRM |
| **Stripe** | Optional, for donations. Your own account, with its usual fee |
| **Chabad Mail** | Not needed. If you are signed in to it on the same domain, Chabad Line opens too |

## What you need

- A server with PHP 8.0 or newer, MySQL or MariaDB, and an address of its own, like `line.yoursite.org`
- A [Twilio](https://www.twilio.com/) account and number: about $1.15 a month, 1 to 2¢ a minute and about 1½¢ a text
- For voicemail as text: Python and 2.5 GB. For call notes: 5 GB more and 8 GB of memory. For a natural menu voice: 1.5 GB. All are optional; without the voice, Twilio reads what you type

## Install

Download `chabad-line.zip` from [Releases](../../releases/latest) and follow [SETUP.md](SETUP.md).

This version is new. The same app already runs as part of a Chabad House's website; this version that stands on its own was tested with made-up calls, texts and donations, so try it with a new number before you move your main one. Setup has a button to go back.

Questions: apps@chabadbuffalo.com

**Using Claude or another AI?** Give it the folder and ask it to read [SETUP.md](SETUP.md) first. At the end are tips for the AI, from what we learned while making this app.

## Thanks

The Salesforce connection uses ideas from [Shluchim Connect](https://github.com/netzih/shluchim-connect).

## License

GPL v2 or later. `line/twilio-voice-2.19.2.min.js` is Twilio's and `sa/PHPMailer` is PHPMailer's (LGPL 2.1), each under its own license. The emoji list and its search words come from unicode-emoji-json and emojilib (both MIT). The optional voice program downloads [Kokoro](https://github.com/thewh1teagle/kokoro-onnx) (Apache 2.0 and MIT) when you install it.
