---
id: 6ff1f4fc-b431-44f1-861e-f0c0db96cc86
blueprint: email_template
title: 'Payment confirmed'
subject: 'Payment confirmed, {{ contact.first_name }}'
preview: 'We have received your payment.'
description: 'Receipt after successful payment.'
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
        text: 'we have received your payment of '
      -
        type: text
        text: "€19.99"
        marks:
          -
            type: bold
      -
        type: text
        text: ' on {{ date }}. Thank you.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'Your access is open to you from now on.'
brand: nordlicht
---
