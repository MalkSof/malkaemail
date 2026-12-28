# Data and how it is protected

| Data                                     | Classification | Protection                                                                    |
| ---------------------------------------- | -------------- | ----------------------------------------------------------------------------- |
| Contacts, consent and their activity     | Confidential   | Isolated by company. Exporting them is a separate permission, and is recorded |
| Emails of deleted or unsubscribed people | Confidential   | Only a SHA-256 is kept, to keep blocking the address                          |
| Imported files                           | Confidential   | Private storage. Deleted when the import finishes, or after a week            |
| Credentials of SES and SMTP              | Sensitive      | Encrypted with `APP_KEY`. Never sent to the browser                           |
| Passwords and two-factor secrets         | Sensitive      | bcrypt and encryption, by Laravel Fortify                                     |
| Abuse reports                            | Confidential   | Only administrators of the server                                             |
| Access requests                          | Confidential   | Only administrators of the server. Deleted when the account is created        |
| Activity log                             | Internal       | Only added from the application. Without passwords or credentials             |
| Images of emails                         | Public         | Random names. Location and other hidden data are removed from JPG and PNG     |

The data of a deleted company is erased by the task that runs every five minutes. Backups keep it until
they expire. The details of opens and clicks are erased after `MALKA_EVENTS_MONTHS` months.
