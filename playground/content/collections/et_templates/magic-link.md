---
id: 25f3765e-8d7d-4e94-8064-2685d59de3af
blueprint: email_template
title: 'Login link'
subject: 'Your login link, {{ contact.first_name }}'
preview: 'One click and you are in.'
description: 'Passwordless login. Deliberately carries two unknown merge variables, to show that "unknown tags stay in place".'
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
        text: 'click the link and you will be signed in:'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'Log in now'
        marks:
          -
            type: link
            attrs:
              href: '{{ login.magic_url }}'
  -
    type: paragraph
    content:
      -
        type: text
        text: 'The link expires in {{ login.expires_in }}. If this was not you, ignore this email.'
brand: nordlicht
---
