<x-mail::message>
# Your breakfast at Lodge@Nyala

Hello {{ $name }},

Choose your breakfast from our menu: one option from each of Starter or Cereal, Bread, Eggs and Fruit, and two from Meats, for each guest. You can add anything you would like left out or any special request.

<x-mail::button :url="$breakfastLink">
Choose my breakfast
</x-mail::button>

Please order by {{ $cutoffTime }} the evening before. You can change your order until then.

This link is only for your stay. Please do not forward it.

Lodge@Nyala
</x-mail::message>
