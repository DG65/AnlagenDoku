# DG65-Toolkit Anlagendoku (system documentation)

[![Symcon](https://img.shields.io/badge/Symcon-PHPModul-blue.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Modul Version](https://img.shields.io/badge/Modul%20Version-0.5.0-blue.svg)](https://github.com/DG65/AnlagenDoku)
[![Symcon Version](https://img.shields.io/badge/Symcon%20Version-7.0%2B-blue.svg)](https://www.symcon.de/de/service/dokumentation/installation/)
[![License](https://img.shields.io/badge/License-PolyForm%20Noncommercial%201.0.0-green.svg)](LICENSE)
[![PayPal](https://img.shields.io/badge/PayPal-Donate-00457C.svg)](https://paypal.me/DietmarGureth)

🇩🇪 [Deutsche Version](README.md)

Part of the **DG65-Toolkit** — tools unrelated to energy, for any Symcon installation.

Creates handover documentation of the Symcon installation at the push of a button:

- **Technical manual**: complete, with object IDs, connection chains, filtered configuration, parts list by manufacturer, dependencies, archive, module versions, and licenses and costs of the modules. For installers and professionals.
- **Operator manual**: easy to understand, sorted by rooms, with explanations, switching times, low batteries and help in case of faults. Without IDs and configuration, to be handed to the residents.
- **Service record**: compares the ordered scope with what is found in the system, with a survey per room and a page for the signatures. Without prices for the services.
- **Change report**: compares the saved handover state with the current state.

All four documents are created as PDF. Each contains a table of the modules used with manufacturer, license, private and commercial use and price. The technical manual of a large system has several hundred pages, a table of contents and bookmarks help to find your way. Configuration values longer than 600 characters are shortened and marked as such. Form and documents appear in the language of the Symcon console, German or English.

Status: v0.5.0, see [CHANGELOG.md](CHANGELOG.md) (German).

**Beta:** Search the Module Store for the exact name “DG65-Toolkit Anlagendoku”, otherwise the beta is not shown. So far the module has been tested with Symcon 10.0. Questions and feedback: [thread in the Symcon forum](https://community.symcon.de/t/beta-modul-dg65-toolkit-anlagendoku-uebergabedokumentation-auf-knopfdruck/145344) (German).

## First steps

1. Create an instance “DG65-Toolkit Anlagendoku”.
2. Fill in letterhead and installation. With Symcon 9.1 or newer, “🧭 Setup assistant” at the top of the form guides you through steps 2 and 3 on four pages. It only enters the details, they are saved with “Apply”.
3. Select the category with the rooms under “Operator manual”. This is not needed with the module Raumstruktur. The line below shows where the rooms come from.
4. Click “Apply”, then “Create documentation”. A run takes from a few seconds to about two minutes, depending on the size and load of the system.
5. The documents are stored as media objects below the instance. The module does not write files to any other folder of the Symcon server.

For the change report, click “Save handover state” at handover and “Create change report” later.

## Service record

1. Tick what was ordered under “Ordered scope”. Enter the quantity only if it was agreed. Special requests go into “Further services”.
2. Click “Apply”, then “Create service record”. When the form is opened again, the quantities found are shown next to the order.
3. Check the state. “Automatic” proposes it from the quantity. Services marked “by hand”, such as scenes or voice control, are not recognized, so choose their state yourself.
4. Create the record again and have it signed at handover.

Counted are functions, not cables, installation or working time. Each device counts once, in the first room that contains it and with its main function: a motion detector that also measures the brightness is a motion detector. For the infrastructure, the record lists operating system, Symcon version, license scope and each gateway with its number of devices. Who supplied computer and licenses is set by hand. Devices without a room are missing, except for the central equipment and thermostats whose name contains the room (“Thermostat bathroom”). The record does not replace a survey under construction contract law.

## Maintenance plan

The operator manual contains a table of what has to be done and when, the next task first. Overdue tasks and those due soon are highlighted.

- Weak batteries, devices that have not reported for a long time and expiring licenses from “Licenses and terms” are added automatically. Whatever renews itself is left out.
- Three tasks are preset: check the backup, update Symcon and modules, check the firmware of the devices. Interval 0 takes one of them out of the plan.
- Add your own tasks in the form under “Maintenance plan”. The next date results from “Last done” and the interval in months. Without a date the table says “set a date”.

The module does not send reminders and checks neither backups nor firmware versions. After maintenance, enter the new date and create the documentation again.

## Parts list

The technical manual sorts the devices by manufacturer. If entries lack a manufacturer, their number is shown at the beginning of the parts list and, after a run, in the form as well. It can be added under “Parts list”. The column “Details” shows what the module recognized, what was entered by hand and where the manufacturer is missing.

MQTT entries with the same topic (`Wallbox/power`, `Wallbox/state`) count as one device. If you enter the manufacturer for one of them, it applies to all. Additional functions without a device of their own are listed at the end under “Without manufacturer information”. They are recognized by the fact that the stated manufacturer is the author of the module, or that another module of the same library integrates the actual device. If this is wrong in a particular case, an entry by hand helps.

For radio devices the manufacturer comes from the device itself:

- **Z-Wave**: manufacturer, firmware and serial number from the details Symcon has stored for the device. Instead of the model, the identifier made of product type and product number is given, for example `0203:1000`. Several instances of the same device count once. If the module does not know the manufacturer, its number is part of the identifier.
- **Matter**: manufacturer and model from the device list of the Matter Configurator. Without it these details are missing.

## Proving changes

A later change to a file cannot be prevented, but it becomes evident:

1. Click “Save handover state”. The module freezes the technical manual and the operator manual in this version as separate files. New runs do not change them.
2. Click “Create service record”. The checksums (SHA-256) of the frozen files appear above the signatures.
3. Print the service record and have it signed, each party keeps a copy. Give the frozen files to the operator and keep a backup yourself.

“Check documents” compares the files in Symcon with the stored checksums. The signed paper is what counts, because anyone with full access to the system could change both the file and the stored checksum. Check a copy with `Get-FileHash file` (PowerShell) on Windows, `shasum -a 256 file` on macOS and `sha256sum file` on Linux. Spaces and upper or lower case do not matter.

A new handover state overwrites the old one including its documents. This is not a digital signature. If you need one, sign the PDF on your own computer.

## Licenses and costs of the modules

Every document lists the modules used with manufacturer, e-mail address, license, private and commercial use and price. Before commercial use you can see which authors you need to ask. Enter the price you were quoted in the form under “Licenses and costs of the modules”. Without an entry the field stays empty; for known purchased licenses it shows the list price. Price and note therefore also appear in the documents for the operator. Installed modules without an instance are only listed in the technical manual.

License, use and e-mail address come from a list supplied with the module; its date is shown below the table. It was read from the public information of the authors and comes without guarantee, the license text of the author applies. “Not specified” does not mean free.

## Licenses and terms

“Licenses and terms” lists what is limited in time: provider, licensee, expiry date, who renews and what is missing afterwards. The table appears in the operator manual and in the service record. Whatever ends within 90 days is highlighted there. Prices are not included.

- Symcon and IPSView are entered automatically, the end of the subscription is read from the system. The date read always applies, even if the form contains another one. From the IPSView license only this date is used, not the name, e-mail address or key.
- Please enter the edition of IPSView (Standard or Professional), it cannot be recognized reliably.
- Please add other services by hand, for example cloud services of manufacturers.

The survey counts Symcon visualizations and IPSView views. Views with “Sicherung”, “Backup”, “Kopie” or “Copy” in their name do not count. Others can be unticked under “Ordered scope” in the list “Visualizations and views”.

A heat pump integrated via two modules of the same manufacturer (for example HeishaMon and the Panasonic cloud) counts once, the second way is given in brackets. Two instances of the same module count as two devices. A battery storage without a device of its own counts as soon as the inverter reports a state of charge above 0.

## Credentials

Passwords, tokens, keys, hook addresses, radio codes, vehicle numbers, license plates and coordinates are removed while reading, and so are e-mail addresses and logins unless you choose to show them. A license plate is only recognized by the field name, not inside an object name. They are recognized by the field type in the form, the field name and the look of the value. A short secret in an inconspicuously named field can slip through: please look through the technical manual once before passing it on and enter missing field names under “Further filter words”. Random strings are only recognized by their look from 32 characters on, shorter ones look like serial numbers.

**Addresses:** IP addresses and host names in the home network are part of the technical manual, because whoever looks after the installation needs them. Public addresses, including those of DynDNS, remote access and cloud services, are replaced by “*** public address ***” unless “Show public addresses” is switched on. A host name is recognized in internet addresses (`https://…`), in fields such as “Host” and, for known DynDNS services, in free text as well. The sources of modules, such as GitHub and symcon.de, stay visible. A domain of your own in the middle of a text can remain. Conversely, a version number with four parts can look like an address and is then removed.

**Forms of other modules:** Which fields contain a password is only stated in the configuration form of the respective module. That is why the module also reads these forms if necessary, and for error texts and the Matter device list as well. It does not press any buttons there and changes nothing. Building a form, however, runs code of the other module and can take time. After two answers of more than 15 seconds, no further instances are queried. If a form cannot be read, the configuration of that instance is left out instead of appearing unchecked.

## Limits

- The module only reads. It changes nothing in the installation.
- Sockets are recognized by their own power and energy measurement or by the name. A socket without measurement that is simply called “Lamp” appears as a lamp.
- Script contents are not included. The change report only shows that a script has changed.
- Changed passwords cannot be detected because they are not stored.

## Functions

```php
ADOK_Generate(int $InstanceID): bool;         // create technical and operator manual
ADOK_SaveBaseline(int $InstanceID): bool;     // save handover state, freeze documents
ADOK_CheckDocuments(int $InstanceID): bool;   // compare frozen documents with their checksums
ADOK_GenerateServiceRecord(int $InstanceID): bool; // create service record
ADOK_GenerateDiff(int $InstanceID): bool;     // create change report
ADOK_GetLastMessage(int $InstanceID): string; // message of the last run
```

## License

[PolyForm Noncommercial 1.0.0](LICENSE): free for private and non-commercial use. Commercial use, including by installation companies, requires a license: dietmar@gureth.eu.
