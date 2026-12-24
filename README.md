# mod_coassemble — Coassemble for Moodle

Moodle activity module that embeds the **full Coassemble authoring experience** inside Moodle via the Headless / Embed API.

Teachers create and edit learning objects in the Coassemble Course Builder iframe. Learner delivery (player, completion, gradebook) is available only after a Coassemble course is linked to the activity.

This package lives in its **own repository** and installs as `mod/coassemble`.

## Links

- **Source code:** https://github.com/coassemble/moodle-mod_coassemble
- **Support and bug reports:** Email [gday@coassemble.com](mailto:gday@coassemble.com), or log in at [coassemble.com](https://coassemble.com) and use the support chat.
- **Documentation:** [Installation](INSTALL.md), [support](SUPPORT.md), and [Coassemble API documentation](https://developers.coassemble.com/get-started)

## Subscription required

The Coassemble plug-in requires a commercial subscription to Coassemble, with available plans for clients and partners. For more information, please contact [moodle@coassemble.com](mailto:moodle@coassemble.com), or visit [moodle.coassemble.com](http://moodle.coassemble.com).

The plugin is free to download and install; a Coassemble subscription is not
included. API access and authoring entitlement are required.

## External services disclosure

This plugin communicates with the **Coassemble** platform (an external, paid service — [coassemble.com](https://coassemble.com)) using API credentials configured by a site administrator. Without a Coassemble workspace and API access it does nothing.

Data sent to Coassemble when users interact with an activity:

- For guests, a random identifier scoped to the Moodle session.
- For signed-in users, a **pseudonymous user identifier** derived from the Moodle user id and a site hash (`moodle:<sitehash>:<userid>`) — no username or email is included in the identifier.
- For **authoring sessions only** (`action: edit`), the author's display name and profile picture URL for in-session presence. Learner course and collection views omit both fields.
- A **tenant identifier** derived from this Moodle site (one Coassemble tenant per site).

**Connect Coassemble** (optional, administrators only) sets up the API key without copying it:

- The **Connect Coassemble** button sends the administrator's browser to Coassemble's sign-in server (discovered from the API base URL at `/.well-known/oauth-authorization-server`) to sign in, or create an account, and approve the site. The request carries this site's client ID, return address and a one-time PKCE challenge; no Moodle user data is sent.
- Coassemble's server fetches this site's public client metadata document at `/mod/coassemble/connect/client.php`. It contains the site's full name, its address and the Connect return address.
- On return, the Moodle server exchanges the one-time code for an API key directly with Coassemble. The key is stored as the plugin's API key setting and never appears in a URL, notification or log.
- The plugin settings page then reads the workspace, plan, key mode and connection details for the stored key from `/api/v1/headless/connection`.

Connect needs the site and the API base URL to be https. Sites that can't use it paste a key from the Coassemble developer console instead.

Data received from Coassemble: course metadata (titles, publish state), learner progress/completion/score tracking, and signed embed URLs. Progress data is mirrored into the plugin's tables to drive Moodle grades and activity completion, and is covered by the Moodle Privacy API (export and deletion). See Coassemble's [privacy policy](https://coassemble.com/privacy-policy) for how the service handles data.

Removing learner profile fields applies to future embed requests. It does not
erase profile data previously stored by Coassemble. Moodle's gradebook, completion
tracking and Progress report remain available; the external analytics embeds
(including screen and question breakdowns) have been removed.

## Requirements

| Component | Version |
|-----------|---------|
| Moodle | 4.1 – 5.3 (`$plugin->supported`) |
| PHP | 8.1+ |
| Coassemble plan | Paid subscription with API access **and** `api_authoring` |

Optional builder features default to on and can be disabled under the plugin's
site settings. AI generation, Google Drive import and OneDrive import are
site governance controls, independent of plan entitlements. Disabling AI also
removes the AI creation choice and rejects AI creation requests. The following
features additionally require Coassemble entitlements:

| Builder feature | Additional Coassemble entitlements |
|-----------------|------------------------------------|
| Narrations | `narrations` |
| Translations | `api_advanced` and `translations` |
| Brand voice | `brand_kit` |

These are in addition to `api` and `api_authoring`. The plugin cannot detect
entitlements. Narration usage draws from the shared workspace allowance.
Publishing is controlled by Moodle's `mod/coassemble:manage` capability; it has
no separate feature setting or Coassemble publishing entitlement.

Moodle 5.1+ Activities overview shows managers the remote course title,
publication state and relationship, with the same cached metadata as the
Coassemble index. Learners retain Moodle completion and grade information.

## Install

See [INSTALL.md](INSTALL.md) for the full checklist.

Install from a release ZIP via **Site administration → Plugins → Install plugins**,
or place this repository's contents in a `mod/coassemble` folder under your Moodle
root and complete the upgrade at **Site administration → Notifications**.

Configure **Site administration → Plugins → Activity modules → Coassemble**: choose **Connect Coassemble**, or paste an API key, then run **Test connection** (list + authoring probe).

On a dedicated Coassemble server, set **API base URL** to the server's API address and **Coassemble app URL** to its app address (default `https://coassemble.com`). The app URL is only used for the **Manage this connection in Coassemble** link to the developer console.

## Teacher flow (core)

1. Add a **Coassemble** activity and save its name, description, grading and initial create flow.
2. **Save and display** opens the selected **Start from scratch**, **Generate with AI**,
   or **Use an existing course** flow directly. New content uses Builder 2. Opening
   an unlinked activity without saving offers creation choices before creating a draft.
3. The existing-course path opens a native Moodle library with title search and
   paging. Legacy courses and hosted SCORM packages are visible but unavailable.
4. Select **Use this course** to share the original, or **Make a copy** for a separate
   course. Editing or publishing a linked original changes it wherever it is used.
5. Publish and revert inside the Coassemble builder. Use **Manage content** to
   check publication status, duplicate, unlink or export SCORM.
   Remote deletion is available only for created/copied courses with no other
   Moodle activities pointing to them. Unlink leaves the remote course intact.
6. Learner, builder and collection views retain Moodle’s standard course navigation,
   breadcrumbs, activity header, completion information and footer.

Teachers can also open **Course → More → Coassemble course library** before
adding an activity. The per-course **Coassemble activities** index shows course
titles, publication state, origin and progress-report links; metadata is cached
for up to five minutes and refreshed after local content changes.

Unlinking or switching to a duplicate clears that activity's local progress,
grades and completion, with confirmation. It does not delete the original
Coassemble course or its learner records. Shared-course counts cover this Moodle
site; they cannot detect references from another site or the Coassemble web app.

## Learner delivery

Moodle embeds the Headless course player using a signed URL it requests for each
learner. The activity uses Headless tracking for grades and completion. The
Moodle activity does not run SCORM packages. Teachers can export a SCORM package
from **Manage content**. Hosted SCORM packages appear as unavailable items in the
course library. A separate Author guide will cover SCORM package behavior.

Guests can resume within the same Moodle session. On a shared device, end
the session between visitors. Moodle skips progress, grades and activity
completion for guests.

### When tracking syncs

- When the player sends a progress, commencement, or completion event through
  `window.postMessage`, Moodle calls `mod_coassemble_update_progress`. The event
  triggers the sync. Moodle reads the signed-in learner's `progress_percent`,
  `completed`, `score`, and `passed` from `GET /api/v1/headless/trackings`.
- The signed webhook at `/mod/coassemble/webhook.php` applies commencement,
  completion, and any progress from the event payload to matching activities
  where the learner is enrolled. Moodle registers for `course.commenced`,
  `course.completed`, `course.created` and `course.generated`. When AI finishes
  building a course, Moodle looks up its owner and sends a notification for
  each linked activity where they can still author content. A course-created
  event without a learner identifier does not update learner tracking.
- **Refresh learner progress** fetches tracking from Headless for the linked
  course and applies results for enrolled learners. The **Progress report**
  respects Moodle groups, groupings, and the teacher's permissions.

Moodle stores the results in `coassemble_track`. When syncs run one after
another, each sync keeps the higher of the incoming and stored values for
progress and quiz score. It also preserves any completion or pass already
recorded.

### Grades and activity completion

| Activity setting | What Moodle uses |
|------------------|------------------|
| **Course progress percentage** (default) | Moodle scales the progress percentage to the activity's maximum grade and awards full marks when Coassemble reports completion. **Receive a grade** can be met on a course without a quiz. |
| **Quiz score** | Moodle scales the reported quiz score to the activity's maximum grade. A course without a scored quiz never supplies that grade, so learners cannot meet **Receive a grade** with this method. |
| **Student must complete the Coassemble course** | Moodle uses the mirrored Coassemble completion flag. |
| **Passing grade** | Moodle compares the activity grade with its **Grade to pass**. The Coassemble quiz pass mark and mirrored pass flag do not determine this Moodle condition. |

## Collections

- Existing activity `collectionid` values use `view.php?id=<cmid>&mode=collection`.
  The collection ID is read only from the activity; URL parameters cannot select
  another workspace collection. Manage content links to that configured collection.
- The standalone `collection.php` endpoint has been removed. There is no collection
  picker in the activity settings.

## Identity mapping

| Headless field | Default |
|----------------|---------|
| `identifier` for guests | `moodle-guest:<sitehash>:<random token>` |
| `identifier` for signed-in users | `moodle:<sitehash>:<userid>` |
| `clientIdentifier` | `moodle-site:<sitehash>` (one tenant per Moodle site) |

## Capabilities

| Capability | Purpose |
|------------|---------|
| `mod/coassemble:view` | Open activity |
| `mod/coassemble:author` | Launch builder |
| `mod/coassemble:manage` | Publish / duplicate / SCORM / report / refresh |
| `mod/coassemble:addinstance` | Add activity to course |

## Security notes

- API key stays on the Moodle server only.
- Fresh signed embed URLs are minted per page load; do not cache across users.
- postMessage handlers check `event.origin` and `event.source`.
- Webhook signatures use HMAC SHA-256 over `{timestamp}.{raw_body}`.
- Connect starts only from a POST with sesskey by a site administrator. Its state is single-use, tied to the administrator's session and user account, and the code exchange is protected by PKCE (S256).
- Connect only trusts sign-in server metadata whose `issuer` is the API base URL's origin, with the authorization and token endpoints on that same origin. Discovery and the token exchange verify TLS certificates and don't follow redirects.

## Docs in this package

- [INSTALL.md](INSTALL.md) — install checklist
- [SUPPORT.md](SUPPORT.md) — runbook
- [COMPATIBILITY.md](COMPATIBILITY.md) — Moodle / API matrix
- [CHANGELOG.md](CHANGELOG.md)

## License

GNU GPL v3 or later (Moodle plugin standard).
