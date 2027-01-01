---
id: 71732d48-00ec-4c08-ad10-23c7de3890e4
blueprint: email_template
title: 'Welcome'
subject: 'Welcome to {{ sender.name }}, {{ contact.first_name }}'
preview: 'Glad you are here.'
description: 'Welcome after sign-up. Campaign layout.'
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
        text: 'glad you signed up. We will write to you as {{ contact.full_name }} at {{ contact.email }}.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'An exercise to take away every two weeks, nothing more.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'If it does become too much, unsubscribe here.'
        marks:
          -
            type: link
            attrs:
              href: '{{ unsubscribe_url }}'
brand: nordlicht
---
