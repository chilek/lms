[![Build Status](https://travis-ci.com/chilek/lms.svg?branch=master)](https://travis-ci.com/chilek/lms)

# Lan Management System (LMS)
LMS (LAN Management System) is a package of applications for managing LAN networks. 
Its main goal is to provide the best service to customers, as seen in large ISP companies. 
LMS is written in PHP, Perl and C and can use MySQL or PostgreSQL as its database backends. 
The following features are provided at the time: customer database (names, addresses, phones, comments, etc),
computers inventory (IP, MAC), simple financial system suited for network operations, financial balances and invoices, email warnings to users, automatic billing schedule, ability to generate (almost) any kind of config file ie. ipchains/iptables firewall scripts, DHCP daemon configuration, zones for bind, /etc/ethers entries, oident, htb and more, visualization of bandwidth consumption per host, request tracker system (Helpdesk), timetable (Organizer).

## Composer-managed frontend assets

Run `composer install` (or `composer dump-autoload` if dependencies are already installed)
after updating LMS. Composer recreates the frontend asset symlinks automatically, including
when using a custom vendor directory. The Composer vendor directory must match
`[directories] vendor_dir` in `lms.ini`. Do not skip scripts when rebuilding the links.
