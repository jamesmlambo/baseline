<x-mail::message>
# Welcome to Lodge@Nyala

Hello {{ $name }}, you are checked in. Enjoy your stay!

Use the guest portal on your phone to order meals, book the spa or leisure facilities, ask for anything you need and see your bill.

<x-mail::button :url="$portalLink">
Open the guest portal
</x-mail::button>

This link is only for your stay and stops working after you check out. Please do not forward it. You can also scan the QR code in your room.

Lodge@Nyala
</x-mail::message>
