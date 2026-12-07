# kotlinx.serialization: keep generated serializers of the API models.
-keepattributes *Annotation*, InnerClasses
-keepclassmembers @kotlinx.serialization.Serializable class com.zamzamint.ims.data.** {
    *** Companion;
    kotlinx.serialization.KSerializer serializer(...);
}
-keep class com.zamzamint.ims.data.**$$serializer { *; }
# Retrofit interfaces
-keep,allowobfuscation interface com.zamzamint.ims.data.ImsApi
