# Security

What to protect, against whom, and which risks are accepted. It sets the proportions for whoever
writes or reviews code here: take the threats below seriously, and add nothing against the others. What to check
in a diff stays in `REVIEW.md`, who may do what in `docs/cahier-des-charges.md` (§3).

A weakness still open in the app is told to the owner directly: never written in this file, an issue, a
commit or a pull request before it is fixed.

## What to protect, most important first

1. **What athletes say about their body**: check-ins (sleep, stress, soreness, mood), notes about pain,
   sessions and loads. For the athlete, and for their active coach within the rule below. Never for another
   athlete, another coach or a former one, an admin who isn't their coach, nor a log line.
2. **Accounts**: passwords, open sessions, roles, invitation and password reset links.
3. **The training history.** Months of sets can't be typed again: losing or corrupting them is as serious as
   leaking them.
4. **A coach's work**: their programs and private exercises, for them and the athletes they are written for.
5. **Production**: the server, its database, and the secrets that open them (`.env`, deployment key, CI
   tokens).

**What a coach sees of an athlete**: the programs they wrote for them, and the sessions launched on those
programs since the coaching began, with their results, notes and check-ins. Nothing older, nothing from
another coach's programs or those the athlete wrote alone, and nothing at all once it ends. The full rule is
in `docs/cahier-des-charges.md`, §3.

**What the database holds encrypted**: the check-ins (ratings and note), the athletes' notes on a session or an
exercise, and their coach's comments, with a key that is never in the database nor in the repository (`HealthDataCipher`,
`docs/production.md`). A new column for what athletes say about their body, or what may repeat it, takes the type `encrypted_text` or
`encrypted_integer`. Sets, loads, RPE and durations stay in clear: the records are computed in SQL.

**What stays on the phone**: to play a session without a network, the browser keeps a copy of its page
(exercises, prescription, coach's notes, sets), never a check-in nor an athlete's saved note. It goes with the end
of the session, the login page, or after a day. The sets not sent yet stay until the server has them, and are only
sent for the account that typed them. A note being typed when the network goes waits in the tab until it is sent
(`assets/offline_sets.js`).

## Against whom

- **A logged-in user who tries what isn't theirs**: another id in a URL, a changed `LiveProp`, an
  action called by hand. The first threat: anyone invited has an account, and the browser is never
  trusted.
- **A former coach**, or someone whose invitation was cancelled: access ends with the link, at once.
- **A stranger on the internet**, most often a robot: tries passwords, known flaws, forged links and
  forms. Without an account, no user's data answers them.
- **Someone who gets a copy of the database**, or a backup of it, without the server: they can't read what is
  encrypted.
- **What a user types or uploads**, shown to someone else: a note, a name, a video link, a photo.
- **What enters through the repository**: a pull request, an issue or a comment written to steer an
  agent or reach a CI secret, or a compromised dependency.

## Accepted risks

Not findings, and nothing to build against them unless the owner asks:

- **The admin and whoever runs the server are trusted**, though the app's pages show an admin no
  training data but their own and, as a coach, their athletes' (the same rule as any coach). Encryption doesn't protect from someone who holds the server: the key is there.
- **Someone holding an unlocked phone** that is logged in acts as its owner. Playing a session never asks for
  the password again: at the gym, it would cost every athlete more than it protects.
- **A password is enough to log in**: no second factor while the app is in beta.
- **A profile photo opens for whoever has its address**, which is random and can't be guessed.
- **An invitation belongs to whoever holds its link**, even with another email than the invited one:
  people often have several.
- **The providers are trusted for their part**: the host, the mail server, GitHub, the browsers' push
  services, YouTube (which knows a video was watched).
- **The app may be down for a while**, by a failure or an attack. Losing data is not accepted.
- **The fixtures' accounts and passwords are public**: they exist in development and tests, never in
  production.
- **A targeted attack with large means** (a state, a flaw nobody knows yet) is out of reach.

## How to decide

- What `REVIEW.md` lists is a finding by itself. Outside its lists, a security finding names one of the people
  above, the request they send and what they get: without all three, it is not one.
- A protection that slows down an athlete during a session needs a threat of this file behind it, and the
  owner's agreement.
- Use what Symfony already provides, set as its documentation says, before writing a protection.
- An accepted risk stays accepted only as written: a change that widens it (a photo that shows more
  than a face, a new kind of health data, a new provider, a payment) goes back to the owner.
- In doubt about who may see an athlete's data: nobody more than this file says.
