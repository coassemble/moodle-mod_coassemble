<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * English language strings for mod_coassemble.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['authoringnote'] = 'After you save this activity, open it to launch the Coassemble builder and create your learning object. Learner delivery is available only once a course is linked.';
$string['backtoactivity'] = 'Back to activity';
$string['backtocourse'] = 'Back to course';
$string['backtopreview'] = 'Back to teacher preview';
$string['builder_iframe_title'] = 'Coassemble course builder';
$string['cachedef_coursemetadata'] = 'Coassemble course titles and publish state';
$string['coassemble:addinstance'] = 'Add a new Coassemble activity';
$string['coassemble:author'] = 'Author Coassemble content';
$string['coassemble:manage'] = 'Manage Coassemble content lifecycle';
$string['coassemble:view'] = 'View a Coassemble activity';
$string['coassemblecourseid'] = 'Coassemble course ID';
$string['coassembleheader'] = 'Coassemble content';
$string['collection_heading'] = 'Collection player';
$string['collection_help'] = 'Launch a Coassemble collection embed linked by collection id (advanced).';
$string['collection_iframe_title'] = 'Coassemble collection';
$string['collectionid'] = 'Collection ID';
$string['commenced'] = 'Commenced';
$string['completed'] = 'Completed';
$string['completioncourse'] = 'Student must complete the Coassemble course';
$string['completiondetail:course'] = 'Complete the Coassemble course';
$string['connect_button'] = 'Connect Coassemble';
$string['connect_button_hint'] = 'Opens Coassemble in this window, then brings you back here.';
$string['connect_cancelled'] = 'Connect was cancelled in Coassemble, so nothing has changed.';
$string['connect_connectedby'] = 'Connected by {$a->name} on {$a->date} · key “{$a->key}”';
$string['connect_details_unavailable'] = 'Connection details couldn\'t be loaded from Coassemble just now. Reload this page to try again.';
$string['connect_error_apiurl_https'] = 'Connect needs the API base URL to start with https://, because the API key is sent from there. Update the API base URL below, or paste an API key instead.';
$string['connect_error_discovery'] = 'Coassemble\'s sign-in server couldn\'t be found at the API base URL ({$a}). Check the API base URL setting, then try again.';
$string['connect_error_failed'] = 'Connect couldn\'t finish, so the API key hasn\'t changed. Try connecting again.';
$string['connect_error_https'] = 'Connect needs this site to be served over https, because Coassemble only returns to secure addresses. Paste an API key below instead.';
$string['connect_error_state'] = 'This Connect attempt has expired or was already used. Start Connect again from this page.';
$string['connect_heading'] = 'Connect to Coassemble';
$string['connect_heading_connected'] = 'Connected to {$a}';
$string['connect_intro'] = 'Connect this site to a Coassemble workspace. You\'ll sign in, or create a free account, and approve this site. The plugin then sets itself up, with no API key to copy.';
$string['connect_manage'] = 'Manage this connection in Coassemble';
$string['connect_reconnect'] = 'Reconnect';
$string['connect_reconnect_hint'] = 'Moved to a paid plan, or need a different workspace? Reconnect to switch.';
$string['connect_success'] = 'Connected. Progress updates from Coassemble are set up too.';
$string['connect_success_nowebhooks'] = 'Connected.';
$string['connect_summary_live'] = '{$a} workspace · live key';
$string['connect_summary_test'] = '{$a} workspace · test key · learners see a Test mode badge';
$string['connect_workspace_unnamed'] = 'your Coassemble workspace';
$string['connection_authoring_failed'] = 'API list access works, but authoring failed: {$a}. Confirm the workspace plan includes api_authoring.';
$string['connection_authoring_note'] = 'List + authoring checks both passed.';
$string['connection_authoring_ok'] = 'Authoring embed issuance succeeded (probe course cleaned up when possible).';
$string['connection_client'] = 'Client: {$a}';
$string['connection_coursecount'] = 'Courses visible to API key (sample page): {$a}';
$string['connection_environment'] = 'Environment: {$a}';
$string['connection_ok'] = 'Successfully connected to the Coassemble Headless API, including authoring.';
$string['connection_workspace'] = 'Workspace: {$a}';
$string['coursegenerated'] = 'Coassemble has finished building the course for "{$a}".';
$string['coursegenerated_open'] = 'Open activity';
$string['error_apirequest'] = 'Coassemble could not complete the request. Please try again. If the problem continues, contact your site administrator.';
$string['error_coursechanged'] = 'This activity is already linked to a different course. Reload the activity before continuing.';
$string['error_creationflow'] = 'This creation option is not available. Choose another way to create your course.';
$string['error_embedurl'] = 'Coassemble did not return a valid signed embed URL.';
$string['error_nocollection'] = 'No Coassemble collection is linked to this activity.';
$string['error_nocourseyet'] = 'No Coassemble learning object is linked yet. An author needs to create or choose a course first.';
$string['error_notconfigured'] = 'Coassemble API credentials are not configured. Ask a site administrator to set them under Site administration → Plugins → Activity modules → Coassemble.';
$string['error_postrequired'] = 'Please use the activity button to submit this action.';
$string['error_scaleunsupported'] = 'Coassemble does not support scales. Choose Point or None for the grade type.';
$string['error_webhookregister'] = 'Coassemble did not return a webhook signing secret.';
$string['event_api_request_failed'] = 'Coassemble request failed';
$string['flow'] = 'Initial create flow';
$string['flow_ai'] = 'Generate with AI';
$string['flow_existing'] = 'Use an existing course';
$string['flow_help'] = 'Start from scratch, generate with AI, or choose a course from the Coassemble workspace. Save the activity first; choosing an existing course will then open the library without creating a new course.';
$string['flow_scratch'] = 'Start from scratch';
$string['grademethod'] = 'Grading method';
$string['grademethod_help'] = 'Course progress percentage gives a grade based on progress, even on courses without a quiz. Quiz score gives a grade only after Coassemble reports a score. If the course has no scored quiz, learners using Quiz score cannot meet the Receive a grade completion condition.';
$string['grademethod_noquiz'] = 'The linked course has no scored quiz in its course outline. With Quiz score grading, learners cannot meet the Receive a grade completion condition until Coassemble reports a quiz score. Use Course progress percentage if you want to grade this course without a quiz.';
$string['grademethod_note'] = 'On a course with no scored quiz, Quiz score cannot meet the Receive a grade completion condition. Course progress percentage gives a grade even without a quiz.';
$string['grademethod_progress'] = 'Course progress percentage';
$string['grademethod_quizunknown'] = 'Moodle could not verify whether the course available to learners has a scored quiz.';
$string['grademethod_score'] = 'Quiz score';
$string['library'] = 'Coassemble course library';
$string['library_back'] = 'Back to library';
$string['library_browse_intro'] = 'Browse your Coassemble workspace. To attach a course, add a Coassemble activity and choose Use an existing course, or unlink the current course from Manage content.';
$string['library_choose'] = 'Choose {$a}';
$string['library_copy'] = 'Make a copy';
$string['library_copy_help'] = 'Create a separate copy for this activity. Editing the copy will not change the original course.';
$string['library_deleted'] = 'Deleted course — not available';
$string['library_deleted_badge'] = 'Deleted';
$string['library_draft'] = 'Draft';
$string['library_empty'] = 'No courses found on this page. Try a different title or return to the previous page.';
$string['library_legacy'] = 'Legacy — not available in Moodle';
$string['library_legacy_badge'] = 'Legacy';
$string['library_link'] = 'Use this course';
$string['library_link_help'] = 'Linking uses the original course. Edits and publishing changes made here affect every activity using it and the Coassemble workspace.';
$string['library_pages'] = 'Library pages';
$string['library_published'] = 'Published';
$string['library_scorm'] = 'SCORM package — not available';
$string['library_scorm_badge'] = 'SCORM package';
$string['library_screens'] = 'Screens';
$string['library_search'] = 'Search course titles';
$string['library_select_intro'] = 'Choose a course, then use the original or make a separate copy for this activity.';
$string['library_selected'] = 'Course attached to this activity.';
$string['library_status'] = 'Status';
$string['library_thumbnail'] = 'Thumbnail';
$string['library_unavailable'] = 'Course compatibility could not be verified — not available';
$string['library_unavailable_badge'] = 'Unavailable';
$string['library_untitled'] = 'Untitled course';
$string['linkmode'] = 'Course relationship';
$string['linkmode_copied'] = 'Copied for this activity';
$string['linkmode_created'] = 'Created by this activity';
$string['linkmode_linked'] = 'Linked — also used by {$a} other activities';
$string['linkmode_linked_singular'] = 'Linked — also used by 1 other activity';
$string['manage_delete'] = 'Soft-delete';
$string['manage_delete_confirm'] = 'Delete this course in Coassemble and clear this activity’s local progress, grades and completion?';
$string['manage_delete_linked'] = 'This activity links to a shared Coassemble course. Use Unlink to detach it without deleting the original.';
$string['manage_delete_ok'] = 'Course soft-deleted in Coassemble.';
$string['manage_delete_shared'] = 'This course is also used by {$a} other activities. Unlink this activity instead of deleting the course.';
$string['manage_delete_shared_singular'] = 'This course is also used by 1 other activity. Unlink this activity instead of deleting the course.';
$string['manage_duplicate'] = 'Duplicate';
$string['manage_duplicate_confirm'] = 'Make a separate copy, switch this activity to it, and clear this activity’s local progress, grades and completion? The original course will remain unchanged.';
$string['manage_duplicate_ok'] = 'Course duplicated and linked to this activity.';
$string['manage_intro'] = 'Review, publish, duplicate, unlink, or export the Coassemble learning object linked to this activity. Open Edit in Coassemble to revert changes.';
$string['manage_notpublished'] = 'Not published';
$string['manage_publish'] = 'Publish';
$string['manage_publish_confirm'] = '{$a} learners have already started or completed this activity. Publishing makes your changes available to learners. Publish this course?';
$string['manage_publish_confirm_singular'] = '{$a} learner has already started or completed this activity. Publishing makes your changes available to learners. Publish this course?';
$string['manage_publish_ok'] = 'Course published in Coassemble.';
$string['manage_refresh'] = 'Refresh metadata';
$string['manage_refresh_ok'] = 'Metadata refreshed.';
$string['manage_remote_published'] = 'Published';
$string['manage_remote_title'] = 'Remote title';
$string['manage_scorm'] = 'Download SCORM package';
$string['manage_shared'] = 'Shared course';
$string['manage_unlink'] = 'Unlink';
$string['manage_unlink_confirm'] = 'Unlink this course and clear this activity’s local progress, grades and completion? The original Coassemble course and its learner records will remain unchanged.';
$string['manage_unlink_ok'] = 'Course unlinked. The original course in Coassemble is unchanged.';
$string['manage_unpublishedchanges'] = 'Published, with unpublished changes';
$string['messageprovider:coursegenerated'] = 'AI course generation complete';
$string['metadata_cache_help'] = 'Course details are cached for up to five minutes. Refresh metadata in Manage content to update them sooner.';
$string['metadata_unavailable'] = 'Course details unavailable';
$string['modulename'] = 'Coassemble';
$string['modulename_help'] = 'The Coassemble activity embeds the full Coassemble authoring experience inside Moodle. Teachers create and edit a learning object in the builder; learners take that object once it exists.';
$string['modulenameplural'] = 'Coassemble activities';
$string['nav_editcontent'] = 'Edit in Coassemble';
$string['nav_manage'] = 'Manage content';
$string['nav_report'] = 'Progress report';
$string['notyetlinked'] = 'Not linked yet';
$string['origin_copied'] = 'Copied';
$string['origin_created'] = 'Created';
$string['origin_linked'] = 'Linked';
$string['passed'] = 'Passed';
$string['player_iframe_title'] = 'Coassemble course player';
$string['pluginadministration'] = 'Coassemble administration';
$string['pluginname'] = 'Coassemble';
$string['privacy:metadata:coassemble_track'] = 'Stores mirrored learner progress for Coassemble activities.';
$string['privacy:metadata:coassemble_track:commenced'] = 'Commenced timestamp.';
$string['privacy:metadata:coassemble_track:completed'] = 'Completion timestamp.';
$string['privacy:metadata:coassemble_track:passed'] = 'Whether the best quiz attempt passed.';
$string['privacy:metadata:coassemble_track:progress'] = 'Progress percentage.';
$string['privacy:metadata:coassemble_track:score'] = 'Quiz score mirrored from Coassemble (average across scored quizzes).';
$string['privacy:metadata:coassemble_track:timemodified'] = 'Last update time.';
$string['privacy:metadata:coassemble_track:userid'] = 'The Moodle user id.';
$string['privacy:metadata:coassemble_webhook'] = 'Idempotency log of webhook deliveries (no user personal data).';
$string['privacy:metadata:external'] = 'Pseudonymous user and site identifiers are sent to Coassemble to issue embeds and track learning. Display names and profile picture URLs are sent only for authoring sessions, not learner views.';
$string['privacy:metadata:external:avatar'] = 'Author profile picture URL, sent only when editing or previewing content in the builder.';
$string['privacy:metadata:external:clientidentifier'] = 'Tenant key derived from this Moodle site.';
$string['privacy:metadata:external:identifier'] = 'Stable user identifier derived from the Moodle user id.';
$string['privacy:metadata:external:name'] = 'Author display name, sent only when editing or previewing content in the builder.';
$string['progress'] = 'Progress';
$string['refresh_progress'] = 'Refresh learner progress from Coassemble';
$string['refresh_progress_ok'] = 'Progress refreshed for {$a} learner(s).';
$string['report_empty'] = 'No learner progress has been recorded yet.';
$string['reset_tracks'] = 'Delete Coassemble progress and completion records';
$string['score'] = 'Score';
$string['session_error'] = 'The Coassemble embed reported an error. Try reloading.';
$string['session_expired'] = 'Your Coassemble session expired. Reload the page to continue.';
$string['settings_ai'] = 'AI generation';
$string['settings_ai_desc'] = 'Allow AI generation in the course builder and when creating an activity.';
$string['settings_apikey'] = 'API key';
$string['settings_apikey_desc'] = 'Connect fills this in for you. Already have a key from the Coassemble developer console? Paste it here instead.';
$string['settings_apikey_desc_connect'] = 'Set by Connect. Paste a different key to replace it.';
$string['settings_apiurl'] = 'API base URL';
$string['settings_apiurl_desc'] = 'Usually https://api.coassemble.com. If your Coassemble provider runs a dedicated environment, use the API URL they gave you.';
$string['settings_appurl'] = 'Coassemble app URL';
$string['settings_appurl_desc'] = 'Where "Manage this connection in Coassemble" leads. Leave as https://coassemble.com unless your workspace is on a dedicated Coassemble server.';
$string['settings_brandvoice'] = 'Brand voice';
$string['settings_brandvoice_desc'] = 'Show brand voice in the course builder. Requires the brand_kit entitlement in your Coassemble plan.';
$string['settings_builderfeatures'] = 'Course builder features';
$string['settings_builderfeatures_desc'] = 'Choose which features authors can use. All default to on. Some features also require plan entitlements, as noted below; the plugin cannot detect these. Publishing is controlled by the Moodle Manage Coassemble content lifecycle capability.';
$string['settings_credentials'] = 'API credentials';
$string['settings_credentials_desc'] = 'Store your Coassemble workspace API credentials here. The API key must never be exposed to browsers. Authoring requires a plan with API + authoring entitlements.';
$string['settings_googledrive'] = 'Google Drive import';
$string['settings_googledrive_desc'] = 'Allow authors to import content from Google Drive in the course builder.';
$string['settings_narrations'] = 'Narrations';
$string['settings_narrations_desc'] = 'Show narrations in the course builder. Requires the narrations entitlement. Teachers share the workspace narration allowance; this is not a per-teacher limit.';
$string['settings_onedrive'] = 'OneDrive import';
$string['settings_onedrive_desc'] = 'Allow authors to import content from OneDrive in the course builder.';
$string['settings_testconnection'] = 'Test connection';
$string['settings_testconnection_link'] = 'Run connection test';
$string['settings_translations'] = 'Translations';
$string['settings_translations_desc'] = 'Show translations in the course builder. Requires both api_advanced and translations entitlements in your Coassemble plan.';
$string['status_published'] = 'This Coassemble course is published.';
$string['status_unpublished'] = 'This Coassemble course is not published yet. Learners may not see the latest content until you publish.';
$string['status_unpublishedchanges'] = 'This Coassemble course has unpublished changes. Learners see the last published version.';
$string['task_cleanup_webhook_log'] = 'Clean up Coassemble webhook delivery log';
$string['teacherpreview'] = 'Teacher preview';
$string['teacherpreview_description'] = 'Your progress is not recorded in this preview.';
$string['teacherpreview_iframe_title'] = 'Coassemble course teacher preview';
$string['timeauthored'] = 'First linked';
$string['webhook_auto_failed'] = 'Webhook auto-registration failed: {$a}. Progress still syncs when learners use the player; fix the issue and re-save the API key (or re-run the connection test) to retry.';
$string['webhook_auto_needshttps'] = 'Webhooks require this Moodle site to be served over https, so real-time sync is off. Progress still syncs when learners use the player.';
$string['webhook_auto_ok'] = 'Webhook registered automatically — learner progress will sync in near real time.';
$string['webhook_status'] = 'Webhook registration';
$string['webhook_status_ok'] = 'Webhook is registered and its signing secret is stored.';
