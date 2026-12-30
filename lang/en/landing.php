<?php

// Texts of the public page. Only used with MALKA_LANDING=true.
return [
    'title' => 'Malka Mail: open source email marketing for shops',
    'description' => 'Send email campaigns from your own domain and see how many opened and clicked. Open source, in Spanish and English. An alternative to Mailchimp and Brevo.',

    'nav' => ['features' => 'What it does', 'prices' => 'Prices', 'options' => 'How to use it', 'questions' => 'Questions', 'login' => 'Log in', 'skip' => 'Skip to content'],

    'hero' => [
        'title' => 'Your shop’s email, properly sent',
        'text' => 'Design your campaign, choose who gets it and see how many opened it. Malka Mail is open source email marketing for shops and small businesses, in Spanish and English.',
        'request' => 'Request access',
        'register' => 'Create an account',
        'self_host' => 'Install it on my server',
        'price' => 'From US$ :price a month. Free up to :contacts contacts.',
    ],

    // The sample email of the drawing.
    'sample' => [
        'label' => 'Drawing of a sample email coming out of an envelope',
        'from' => 'Café del Sur',
        'subject' => 'The autumn blend is here',
        'title' => '20% off',
        'text' => 'Hi Lucía, this week, on everything in the shop.',
        'button' => 'Shop now',
        'postmark' => 'SENT',
    ],

    'features' => [
        'title' => 'From your customer list to their inbox',
        'editor' => [
            'title' => 'Design by dragging blocks',
            'text' => 'Start from a template or from scratch. Add text, photos, buttons and the name of each customer. Before sending, see how it looks on a phone and send yourself a test.',
            'alt' => 'Malka Mail editor with a discount email and the blocks to add',
        ],
        'report' => [
            'title' => 'Know what happened with each campaign',
            'text' => 'How many emails arrived, how many people opened them, which link they clicked and how many unsubscribed.',
            'alt' => 'Report of a campaign with sent, delivered, opened and clicked emails',
        ],
        'contacts' => [
            'title' => 'Write to the right people',
            'text' => 'Import your contacts from a CSV and organize them with lists, tags and your own fields. Then build segments, such as “customers from Rosario who joined this month”.',
            // The drawing of a segment: name, city and whether it is chosen.
            'segment' => 'Customers from Rosario',
            'people' => [['Lucía Paz', 'Rosario', true], ['Martín Gil', 'Salta', false], ['Ana Ruiz', 'Rosario', true], ['Joaquín Sosa', 'Rosario', true]],
        ],
    ],

    'care' => [
        'title' => 'We take care of the sending',
        'items' => [
            ['Nobody gets the same campaign twice', 'Even if the connection drops or you pause halfway.'],
            ['It goes out from your domain', 'We give you the records to add and check that they are right.'],
            ['Addresses that fail are blocked automatically', 'So are those of people who mark you as spam. It protects your reputation.'],
            ['Unsubscribing takes one click', 'Whoever unsubscribes gets no more emails, even if you import them again.'],
        ],
    ],

    'prices' => [
        'title' => 'Pay less than half of what Mailchimp costs',
        'text' => 'Choose by how many contacts you have. Every plan has every feature.',
        'question' => 'How many contacts do you have?',
        'month' => 'a month',
        'includes' => 'Up to :contacts contacts and :emails emails a month.',
        'versus' => 'On Mailchimp: US$ :price a month',
        'contacts' => 'Contacts',
        'emails' => 'Emails a month',
        'up_to' => 'Up to',
        'free' => 'Free',
        'terms' => 'Prices a month, in US dollars, without taxes. Do you have more contacts? Write to us for a price.',
        'source' => 'Mailchimp: regular price of its Essentials plan for the same contacts and emails, on :date. That day it offered 50% off the first year, and it still cost more. Source:',
    ],

    'options' => [
        'title' => 'Two ways to use it',
        'hosted' => [
            'title' => 'On our platform',
            'text' => 'We run the server and the sending. We are adding shops little by little and review every request.',
        ],
        'own' => [
            'title' => 'On your server',
            'text' => 'It is free and has every feature. You need a server with Docker and an account with Amazon SES or any SMTP provider.',
            'button' => 'See the code on GitHub',
        ],
    ],

    'questions' => [
        'title' => 'Frequently asked questions',
        'items' => [
            ['How much does it cost?', 'On your own server there is no license fee: you only pay for the server and what your sending provider charges. On our platform it is free up to 100 contacts and 300 emails a month. After that you pay by contacts, from US$ 6 a month.'],
            ['Can I bring my contacts from Mailchimp or Brevo?', 'Yes. Export them from there to a CSV file and import it into Malka Mail. You choose which column goes in each field.'],
            ['Does it connect to Tiendanube, Shopify or WooCommerce?', 'Not automatically yet. For now you move your customers with a CSV file.'],
            ['Does it have automations, SMS or WhatsApp?', 'No. Today it sends email campaigns. If you need abandoned carts or automatic sequences, it is not for you yet.'],
            ['Do I need my own domain?', 'Yes, such as yourshop.com. Bulk email from a Gmail or Hotmail address ends up in spam.'],
            ['Can I write to a list I bought?', 'No. Only to people who agreed to receive your emails. That is what keeps everyone’s emails out of spam.'],
            ['What if I want to leave?', 'Export your contacts whenever you want. Since the code is open, you can also keep using the same program on your server.'],
        ],
    ],

    // The guides are only in Spanish.
    'guides' => ['nav' => 'Guides', 'title' => 'Email marketing guides', 'description' => 'Short guides to send better emails from your shop.', 'updated' => 'Updated on :date', 'more' => 'Keep reading'],

    'form' => [
        'title' => 'Request access for your shop',
        'text' => 'We read every request. If we can add you, you will get an email with the link to create your account.',
        'company' => 'Name of the shop or company',
        'email' => 'Email address',
        'message' => 'Tell us how many people you would write to (optional)',
        'privacy' => 'We only use this information to reply to you.',
        'button' => 'Request access',
        'done' => 'We received your request. We will reply by email.',
    ],

    'footer' => ['made_by' => 'Made by Malka Digital', 'code' => 'Source code', 'abuse' => 'Report an email', 'language' => 'Español'],
];
