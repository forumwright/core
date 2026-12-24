<x-fw::choice label="Who can see it" name="who" value="all"
    :options="['all' => 'Everyone', 'members' => 'Members only']" />

<x-fw::choice type="checkbox" label="Diet" name="diet" :value="['veg']"
    :options="['veg' => 'Vegetarian', 'nuts' => 'No nuts']" />
