---
id: 5a019cb7-8451-4b62-8e44-e8edb30121ff
blueprint: email_template
title: 'Subscription cancelled'
subject: 'Sorry to see you go, {{ contact.first_name }} — your subscription ends'
preview: 'We have received your cancellation.'
description: 'Confirmation after a subscription cancellation.'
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
        text: 'we have received your cancellation. Your access stays open until the end of the paid period, and then it ends.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'If you want to come back, you know where we are.'
brand: nordlicht
---
