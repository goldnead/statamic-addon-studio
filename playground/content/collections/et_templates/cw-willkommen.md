---
id: 2c7e15c0-19f7-49cb-a09b-c68d0e3aef19
blueprint: email_template
title: 'Welcome to Chorwerkstatt'
subject: 'Welcome to Chorwerkstatt, {{ contact.first_name }}'
preview: 'What to expect and when we will write.'
description: 'Welcome after sign-up. Campaign layout, Chorwerkstatt brand.'
layout: kampagne
body:
  -
    type: heading
    attrs:
      level: 2
    content:
      -
        type: text
        text: 'Hello {{ contact.first_name }},'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'you are now on the list of {{ sender.name }}. We will write to you at {{ contact.email }} when a new workshop date is set.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'Once a month, plus an exercise that also works without a choir. Nothing more.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'If it becomes too much, unsubscribe here.'
        marks:
          -
            type: link
            attrs:
              href: '{{ unsubscribe_url }}'
brand: chorwerkstatt
---
