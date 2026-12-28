# Permissions

Defined in `app/Enums/TeamRole.php`. The code checks permissions, never roles.

| Permission                        | Owner | Editor | Viewer |
| --------------------------------- | :---: | :----: | :----: |
| See the company and its members   |  yes  |  yes   |  yes   |
| Edit or delete the company        |  yes  |        |        |
| Invite, change and remove members |  yes  |        |        |
| See the activity log              |  yes  |        |        |
| Manage the provider and domains   |  yes  |        |        |
| See contacts, segments and blocks |  yes  |  yes   |  yes   |
| Change and import contacts        |  yes  |  yes   |        |
| Export contacts                   |  yes  |        |        |
| See templates, images, campaigns  |  yes  |  yes   |  yes   |
| Change templates and campaigns    |  yes  |  yes   |        |
| Send, pause and cancel campaigns  |  yes  |  yes   |        |

## Administrators of the server

`users.is_admin` gives access to `/admin` and Horizon. It is only set from the terminal
(`malka:admin`) and always requires two-factor authentication; other users get a 404.
Administrators approve, limit and suspend companies, answer access requests and read abuse reports. They see totals, domains
and subjects, but never the contacts of a company.

`MALKA_OWNERS_NEED_2FA=true` also requires two-factor authentication from the owners of companies.

## Without an account

| Address         | Protection                                                                      |
| --------------- | ------------------------------------------------------------------------------- |
| `/t/o`, `/t/c`  | Signed token. The destination of a click comes from the database                |
| `/u`            | Signed token. Only a POST unsubscribes                                          |
| `/webhooks/ses` | Secret address, expected topic and signature of Amazon                          |
| `/media`        | Random name. Images of emails are public by nature                              |
| `/abuse`        | Five reports every ten minutes for each address. Only administrators read them  |
| `/access`       | Five requests every ten minutes for each address. Only administrators read them |
| `/register`     | With `invite`, needs a random code and the invited email address                |
