# CartScheduler

Volunteers book, or are assigned to, shifts at cart locations. Admins schedule the shifts and find replacements when a volunteer cannot serve.

## Volunteer time

**Holiday**:
A range of whole days, first and last day included, when a volunteer cannot serve.
_Avoid_: Vacation, unavailability, leave

**Availability**:
The weekly hours a volunteer can usually work. It is not a **Holiday**.
_Avoid_: Unavailability

## Assignments

**Assignment**:
One volunteer on one shift on one date.

**Assignment source**:
How an **Assignment** was made: self-booked by the volunteer, or by an admin. It records who made the **Assignment** at that time, not the role that person has now. An **Assignment** made before sources were recorded has an unknown source.

**Assignment issue**:
An **Assignment**, today or later, that its volunteer can no longer do, so a scheduler must find a replacement. Each one has a reason; the first reason is a **Holiday** that covers the shift date.
_Avoid_: Clash, conflict

## Releases

**Release Period**:
The dates whose shifts become reservable at one release, and the range the Shift Assignments Released email covers.
_Avoid_: Outer reservation slice, released period

**Reservation Window**:
All the dates that volunteers can currently book. It is not a **Release Period**.

## Emails

**System email**:
An email about a volunteer's account, such as a welcome email, a password reset, an email address check or a team invitation. It is always sent.

**Notification email**:
Any email that is not a **System email**, such as the Shift Assignments Released email. A volunteer can turn all of them off with one setting, which is on by default.
_Avoid_: Shift notification, optional email

**Shift Reminder**:
A **Notification email** sent a set number of days before a shift date, at a set time of day, listing all of a volunteer's **Assignments** on that date.
_Avoid_: Shift notification, reminder notification
