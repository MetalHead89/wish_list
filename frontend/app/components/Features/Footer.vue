<script setup lang="ts">
const navLinks = [
  {
    title: 'Вишлисты',
    routeName: 'wishlists'
  }
]
</script>

<template>
  <footer class="footer">
    <BlocksContainer>
      <ul>
        <li
          v-for="(link, index) in navLinks"
          :key="index"
        >
          <NuxtLink :to="{ name: link.routeName }">
            {{ link.title }}
          </NuxtLink>
        </li>
      </ul>
    </BlocksContainer>
  </footer>
</template>
