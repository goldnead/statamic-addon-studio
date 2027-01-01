---
id: 93678daa-7d52-4281-af41-751c9895fd49
blueprint: email_template
title: 'Reminder: rehearsal day'
subject: 'In two days, {{ contact.first_name }}'
preview: 'A short reminder about your appointment.'
description: 'Reminder two days before the workshop.'
layout: transactional
body:
  -
    type: paragraph
    content:
      -
        type: text
        text: 'Hello {{ contact.first_name }},'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'we will see you on {{ date }}. We start on time, so please allow a few extra minutes.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'If you cannot make it after all, just let us know. Then someone from the waiting list moves up.'
brand: chorwerkstatt
---
