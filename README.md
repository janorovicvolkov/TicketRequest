# TicketRequest

TicketRequest is a MediaWiki extension for submitting and managing administrative
requests. It includes owner-only ticket checking, reviewer tools, an audit log,
and optional Echo notifications.

## Requirements

- MediaWiki 1.39 or later
- MySQL/MariaDB, PostgreSQL, or SQLite
- Echo (optional)

## Installation

1. Place this directory in `extensions/TicketRequest`.
2. Enable the extension in `LocalSettings.php`:
   ```php
   wfLoadExtension( 'TicketRequest' );
   ```
3. Create the extension tables using the SQL files for your database type in
   `sql/mysql`, `sql/postgres`, or `sql/sqlite`. For a fresh installation, apply
   `ticketrequest.sql`, `ticketrequest_comment.sql`, and `ticketrequest_log.sql`.
   These current schemas include the public ticket ID and status-change reason
   columns. For an existing beta installation with no tickets yet, apply
   `ticketrequest_public_id.sql` to add the public ID column before upgrading.
   If its log table predates the reason column, also apply
   `ticketrequest_log_comment.sql` once. Do not apply a migration after its
   column is already present.
4. Configure the rights for the groups that should submit or review tickets
   (see [Permissions](#permissions)).

## Special pages and features

- `Special:TicketRequest` submits a ticket. Request categories are shown
  according to the user's category-specific rights. Ticket details are parsed
  as wikitext, so standard internal links such as `[[Page]]` and external links
  such as `[https://example.org Example]` are supported.
- Ticket IDs use the format `YYYYMM######`, where the six-digit sequence starts
  at `000001` and resets each month (for example, `202612000001`). This public
  ID is used in ticket lists, logs, owner checks, and detail-page links, the
  database retains a separate internal numeric key for relationships.
- Submission limits are per account and use rolling windows: 1 ticket per hour,
  5 tickets per 24 hours, and 35 tickets per 7 days. Existing submissions count
  toward each limit.
- `Special:TicketCheck` lets a ticket owner view its status and comments and add
  a comment. This page is owner-only, including for managers.
- `Special:TicketDashboard` shows statistics, up to 25 latest tickets, and up
  to 100 tickets handled by the current reviewer.
- `Special:TicketLists` supports category and status filters, ID or subject
  search, pagination, and page sizes of 20, 50, 100, 250, or 500.
- `Special:TicketDetail/<ticket-id>` displays the ticket report, comments, and
  status history. Managers can add a comment, change status, or do both in one
  submission. A status change requires a reason, which is saved in the audit
  log.
- `Special:TicketLogs` shows ticket submissions, status changes and reasons,
  and comments. Logs can be filtered by ticket ID or username and paged in
  batches of 20, 50, 100, 250, or 500.

Submission, owner-comment, and manager-action forms show a review confirmation
before they are submitted. Ticket pages use a responsive, MediaWiki-theme-aware
interface.

When Echo is installed, owners receive an in-wiki notification when a reviewer
changes their ticket's status or adds a comment. The notification links to the
owner-only check page. Owners are not notified about their own comments.
In-wiki notifications are enabled by default while email notifications are disabled
by default. Users can manage their notification preferences through Echo.

## Permissions

The default `user` group can submit all three categories. The `sysop` group
receives `ticketrequest-manage`, `ticketrequest-view-detail`, and
`ticketrequest-view-log` by default. Configure additional groups through
`$wgGroupPermissions`, for example:

```php
$wgGroupPermissions['ticketreviewer']['ticketrequest-manage'] = true;
$wgGroupPermissions['ticketreviewer']['ticketrequest-view-detail'] = true;
$wgGroupPermissions['ticketreviewer']['ticketrequest-view-log'] = true;
```

Category submission rights are `ticketrequest-create-revisiondelete`,
`ticketrequest-create-blockappeal`, and `ticketrequest-create-ipbe`.
`ticketrequest-view-detail` grants access to the dashboard, lists, and detail
pages for the user's own tickets. `ticketrequest-view-log` grants access to the
dashboard, lists, and logs for the user's own tickets. Only
`ticketrequest-manage` grants access to all tickets and enables manager actions.
Reviewer-only pages are omitted from `Special:SpecialPages` for users who do not
have the corresponding access. The owner check page is separate from reviewer
permissions.
