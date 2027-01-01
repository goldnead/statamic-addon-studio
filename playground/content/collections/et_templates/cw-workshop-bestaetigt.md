---
id: c4e52ca1-f06a-44a9-9a20-c6acd897a3ee
blueprint: email_template
title: 'Workshop place confirmed'
subject: 'Your place on {{ date }} is set, {{ contact.first_name }}'
preview: 'Registration and payment are in.'
description: 'Receipt after registration and payment for a workshop.'
layout: transactional
body:
  -
    type: paragraph
    content:
      -
        type: text
        text: '{{ contact.salutation }},'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'your place is booked. We received '
      -
        type: text
        text: "€19.99"
        marks:
          -
            type: bold
      -
        type: text
        text: ' on {{ date }}.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'Bring comfortable clothes and something to drink. We provide the scores.'
brand: chorwerkstatt
---
