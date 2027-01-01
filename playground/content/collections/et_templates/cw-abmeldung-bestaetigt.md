---
id: 5a6ec591-d84d-4079-9feb-0007656a20ed
blueprint: email_template
title: 'Unsubscribe confirmed'
subject: 'You are unsubscribed, {{ contact.first_name }}'
preview: 'We will not write to you any more.'
description: 'Confirmation after unsubscribing from the list.'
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
        text: 'we have received your unsubscribe request. From now on we will no longer write to you.'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'The dates are still listed publicly on our website.'
brand: chorwerkstatt
---
