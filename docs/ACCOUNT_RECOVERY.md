# Account recovery

| Situation | What to do |
|---|---|
| Forgot password | "Forgot your password?" on the sign-in page. The emailed link works once, for 60 minutes. The authenticator code is still needed afterwards; resetting a password never bypasses two-step sign-in. All other sign-ins end. |
| Lost phone, still has recovery codes | On the code page choose "Lost your phone? Use a recovery code". Each code works once and the person is emailed when one is used. Afterwards: Account → Make new recovery codes. |
| Lost phone **and** recovery codes | Someone with hosting access runs `php bin/reset-mfa.php person@example.com` in cPanel Terminal. This clears two-step sign-in and recovery codes, ends all sign-ins and emails the person. The person still needs their password, and must set up two-step sign-in again. Confirm the request with the person **out of band** (in person or by phone) before running it. |
| Forgot password **and** lost phone **and** codes | Do both of the above: CLI reset of two-step sign-in, then the password-reset email. |

What does not exist, on purpose: an Owner button to reset someone's password or two-step sign-in, change their email, see their medical information, or sign in as them. Every reset above is recorded in the security audit log.
